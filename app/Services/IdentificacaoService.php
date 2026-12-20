<?php

declare(strict_types=1);

namespace App\Services;

use App\Libraries\CofreFotos;
use App\Libraries\FotoRecusada;
use App\Models\IdentificacaoModel;
use App\Models\PessoaModel;
use App\Reconhecimento\ImagemRecusada;
use App\Reconhecimento\MotorIndisponivel;
use App\Reconhecimento\MotorReconhecimento;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Shield\Entities\User;
use Config\Reconhecimento;
use DateTimeImmutable;
use Throwable;

/**
 * Identificação facial: regra de decisão, registro da tentativa e auditoria.
 *
 * A imagem da tentativa só passa pela memória (é conferida, regravada e enviada ao motor); o que fica
 * é o resultado, as similaridades, a regra usada e os tempos, em identificacoes e na auditoria.
 *
 * @phpstan-import-type Candidato from MotorReconhecimento
 *
 * @phpstan-type Decisao array{
 *     decisao: string, pessoaId: int|null, similaridade: float|null, similaridadeSegunda: float|null
 * }
 */
final class IdentificacaoService
{
    public const DECISOES = [
        'reconhecido'  => 'Reconhecido',
        'ambiguo'      => 'Parecido com mais de uma pessoa',
        'desconhecido' => 'Não reconhecido',
        'sem_rosto'    => 'Nenhum rosto na imagem',
    ];

    public function __construct(
        private readonly AuditoriaService $auditoria,
        private readonly BaseConnection $banco,
        private readonly CofreFotos $cofre,
        private readonly MotorReconhecimento $motor,
        private readonly IndiceFacialService $indice,
        private readonly Reconhecimento $regra,
    ) {
    }

    /**
     * Reconhece quando a melhor similaridade passa do limiar e supera a segunda pela margem.
     *
     * @param list<Candidato> $candidatos Do mais parecido para o menos, uma pessoa por candidato.
     *
     * @return Decisao
     */
    public static function decidir(int $rostos, array $candidatos, float $limiar, float $margem): array
    {
        $primeiro = $candidatos[0] ?? null;
        $segunda  = isset($candidatos[1]) ? $candidatos[1]['similaridade'] : null;

        if ($rostos === 0) {
            return [
                'decisao'             => 'sem_rosto',
                'pessoaId'            => null,
                'similaridade'        => null,
                'similaridadeSegunda' => null,
            ];
        }

        if ($primeiro === null || $primeiro['similaridade'] < $limiar) {
            return [
                'decisao'             => 'desconhecido',
                'pessoaId'            => null,
                'similaridade'        => $primeiro['similaridade'] ?? null,
                'similaridadeSegunda' => $segunda,
            ];
        }

        // Arredonda a diferença para não decidir por ruído de ponto flutuante (0,46 - 0,41 = 0,0499...).
        $diferenca = round($primeiro['similaridade'] - ($segunda ?? -1.0), 4);

        return [
            'decisao'             => $diferenca >= round($margem, 4) ? 'reconhecido' : 'ambiguo',
            'pessoaId'            => $primeiro['pessoa_id'],
            'similaridade'        => $primeiro['similaridade'],
            'similaridadeSegunda' => $segunda,
        ];
    }

    /**
     * Identificação pela página "Quem sou eu?", com limiar e margem ajustáveis só para teste.
     *
     * @param float|null $limiar         Nulo: o da configuração.
     * @param float|null $margem         Nulo: a da configuração.
     * @param float|null $tempoNavegador Medido pelo navegador (captura e compressão), só para exibir.
     *
     * @return array<string, mixed>
     */
    public function identificarNoLaboratorio(
        User $operador,
        string $conteudo,
        ?float $limiar = null,
        ?float $margem = null,
        ?float $tempoNavegador = null,
    ): array {
        $inicio = hrtime(true);

        if (! $operador->can('laboratorio.usar')) {
            $mensagem = 'Você não tem permissão para usar o laboratório.';

            return $this->resultado(false, 'permissao', 'SEM_PERMISSAO', $mensagem);
        }

        $limiar ??= $this->regra->limiar;
        $margem ??= $this->regra->margem;

        $this->indice->conferirDeTempoEmTempo($this->regra->conferenciaDoIndice);

        try {
            $identificacao = $this->motor->identificar(
                $this->cofre->prepararImagem($conteudo)['imagem'],
                $this->regra->candidatos,
            );
        } catch (FotoRecusada | ImagemRecusada $erro) {
            return $this->resultado(false, 'validacao', $erro->codigo, $erro->getMessage());
        } catch (MotorIndisponivel $erro) {
            log_message('error', 'Identificação sem serviço facial: {mensagem}', ['mensagem' => $erro->getMessage()]);

            $mensagem = 'O reconhecimento facial está fora do ar.';

            return $this->resultado(false, 'inesperado', 'SERVICO_INDISPONIVEL', $mensagem);
        }

        $decisao = self::decidir($identificacao['rostos'], $identificacao['candidatos'], $limiar, $margem);
        $tempos  = $identificacao['tempos'] + ['php' => round((hrtime(true) - $inicio) / 1e6, 2)];

        if ($tempoNavegador !== null) {
            $tempos['navegador'] = round($tempoNavegador, 2);
        }

        $maisParecida    = $identificacao['candidatos'][0]['pessoa_id'] ?? null;
        $identificacaoId = $this->registrar($operador, $decisao, $maisParecida, $limiar, $margem, $tempos);

        if ($identificacaoId === null) {
            return $this->resultado(false, 'inesperado', 'ERRO_INESPERADO', 'Não foi possível registrar a tentativa.');
        }

        return $this->resultado(true, 'sucesso', 'IDENTIFICACAO_FEITA', self::DECISOES[$decisao['decisao']]) + [
            'identificacaoId' => $identificacaoId,
            'decisao'         => $decisao['decisao'],
            'pessoaId'        => $decisao['pessoaId'],
            'candidatos'      => $this->comNomes($identificacao['candidatos']),
            'rostos'          => $identificacao['rostos'],
            'limiar'          => $limiar,
            'margem'          => $margem,
            'tempos'          => $tempos,
        ];
    }

    /**
     * Grava a tentativa e o evento de auditoria na mesma transação.
     *
     * No laboratório, pessoa_sugerida_id é a pessoa mais parecida mesmo quando o rosto não foi aceito:
     * a calibragem precisa saber de quem era a semelhança para simular outros limiares. A coluna
     * decisao diz se ela foi aceita.
     *
     * @param Decisao              $decisao
     * @param array<string, float> $tempos
     */
    private function registrar(
        User $operador,
        array $decisao,
        ?int $maisParecida,
        float $limiar,
        float $margem,
        array $tempos,
    ): ?int {
        $this->banco->transBegin();

        try {
            $id = (int) model(IdentificacaoModel::class, false)->insert([
                'ocorrido_em'          => (new DateTimeImmutable('now'))->format('Y-m-d H:i:s.v'),
                'usuario_id'           => (int) $operador->id,
                'origem'               => 'laboratorio',
                'pessoa_sugerida_id'   => $maisParecida,
                'similaridade'         => $decisao['similaridade'],
                'similaridade_segunda' => $decisao['similaridadeSegunda'],
                'limiar'               => $limiar,
                'margem'               => $margem,
                'decisao'              => $decisao['decisao'],
                'tempos'               => json_encode($tempos, JSON_THROW_ON_ERROR),
            ]);

            $this->auditoria->registrar([
                'modulo'        => 'faces',
                'usuario_id'    => (int) $operador->id,
                'acao'          => 'identificar',
                'entidade_tipo' => 'identificacao',
                'entidade_id'   => $id,
                'descricao'     => 'Identificação facial no laboratório: '
                    . str_replace('_', ' ', $decisao['decisao']) . '.',
                'resultado'     => 'concluida',
            ]);

            $this->banco->transCommit();
        } catch (Throwable $erro) {
            $this->banco->transRollback();
            log_message('error', 'Falha ao registrar identificação: {mensagem}', ['mensagem' => $erro->getMessage()]);

            return null;
        }

        return $id;
    }

    /**
     * Candidatos com nome e tipo da pessoa, numa consulta só.
     *
     * @param list<Candidato> $candidatos
     *
     * @return list<array{pessoa_id: int, foto_id: int, similaridade: float, nome: string, tipo: string}>
     */
    private function comNomes(array $candidatos): array
    {
        if ($candidatos === []) {
            return [];
        }

        $pessoas = model(PessoaModel::class, false)
            ->select('id, nome, tipo')
            ->whereIn('id', array_column($candidatos, 'pessoa_id'))
            ->findAll();
        $porId = array_column($pessoas, null, 'id');

        return array_map(static fn (array $candidato): array => $candidato + [
            'nome' => (string) ($porId[$candidato['pessoa_id']]['nome'] ?? 'Pessoa excluída'),
            'tipo' => (string) ($porId[$candidato['pessoa_id']]['tipo'] ?? ''),
        ], $candidatos);
    }

    /**
     * @return array{sucesso: bool, tipo: string, codigo: string, mensagem: string}
     */
    private function resultado(bool $sucesso, string $tipo, string $codigo, string $mensagem): array
    {
        return ['sucesso' => $sucesso, 'tipo' => $tipo, 'codigo' => $codigo, 'mensagem' => $mensagem];
    }
}

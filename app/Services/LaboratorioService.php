<?php

declare(strict_types=1);

namespace App\Services;

use App\Libraries\CofreFotos;
use App\Libraries\FotoRecusada;
use App\Reconhecimento\ImagemRecusada;
use App\Reconhecimento\MotorIndisponivel;
use App\Reconhecimento\MotorReconhecimento;
use Config\Reconhecimento;

/**
 * Medição de carga da identificação, para o laboratório.
 *
 * Repete o caminho do servidor (conferência e regravação da imagem, chamada ao motor e decisão) com
 * uma imagem de teste e resume os tempos. Não grava nada: são medições de desempenho, não
 * identificações de pessoas, e não entram em identificacoes nem na auditoria.
 *
 * @phpstan-type Resumo array{p50: float, p95: float, maior: float, media: float}
 */
final class LaboratorioService
{
    public const QUANTIDADE_MAXIMA = 10000;

    /** Chamadas descartadas antes de medir (a primeira de cada conexão é mais lenta). */
    private const AQUECIMENTO = 3;

    public function __construct(
        private readonly CofreFotos $cofre,
        private readonly MotorReconhecimento $motor,
        private readonly Reconhecimento $regra,
    ) {
        helper('estatistica');
    }

    /**
     * @return array{sucesso: bool, tipo: string, codigo: string, mensagem: string, quantidade?: int,
     *     servidor?: Resumo, chamada?: Resumo, servico?: Resumo, decisoes?: array<string, int>,
     *     meta?: float, dentroDaMeta?: bool}
     */
    public function medirCarga(string $conteudo, int $quantidade): array
    {
        if ($quantidade < 1 || $quantidade > self::QUANTIDADE_MAXIMA) {
            $mensagem = 'A quantidade deve ficar entre 1 e ' . self::QUANTIDADE_MAXIMA . '.';

            return $this->resultado(false, 'validacao', 'QUANTIDADE_INVALIDA', $mensagem);
        }

        $tempos   = ['servidor' => [], 'chamada' => [], 'servico' => []];
        $decisoes = [];

        try {
            for ($vez = 1; $vez <= self::AQUECIMENTO + $quantidade; $vez++) {
                $medida = $this->identificarUmaVez($conteudo);

                if ($vez <= self::AQUECIMENTO) {
                    continue;
                }

                $tempos['servidor'][] = $medida['servidor'];
                $tempos['chamada'][]  = $medida['chamada'];
                $tempos['servico'][]  = $medida['servico'];
                $decisoes[$medida['decisao']] = ($decisoes[$medida['decisao']] ?? 0) + 1;
            }
        } catch (FotoRecusada | ImagemRecusada $erro) {
            return $this->resultado(false, 'validacao', $erro->codigo, $erro->getMessage());
        } catch (MotorIndisponivel $erro) {
            log_message('error', 'Medição de carga sem serviço facial: {mensagem}', [
                'mensagem' => $erro->getMessage(),
            ]);
            $mensagem = 'O reconhecimento facial está fora do ar.';

            return $this->resultado(false, 'inesperado', 'SERVICO_INDISPONIVEL', $mensagem);
        }

        $servidor = resumir_tempos($tempos['servidor']);

        return $this->resultado(true, 'sucesso', 'CARGA_MEDIDA', 'Medição concluída.') + [
            'quantidade'   => $quantidade,
            'servidor'     => $servidor,
            'chamada'      => resumir_tempos($tempos['chamada']),
            'servico'      => resumir_tempos($tempos['servico']),
            'decisoes'     => $decisoes,
            'meta'         => $this->regra->metaServidorP95,
            'dentroDaMeta' => $servidor['p95'] <= $this->regra->metaServidorP95,
        ];
    }

    /**
     * @return array{servidor: float, chamada: float, servico: float, decisao: string}
     */
    private function identificarUmaVez(string $conteudo): array
    {
        $inicio        = hrtime(true);
        $imagem        = $this->cofre->prepararImagem($conteudo)['imagem'];
        $identificacao = $this->motor->identificar($imagem, $this->regra->candidatos);
        $decisao       = IdentificacaoService::decidir(
            $identificacao['rostos'],
            $identificacao['candidatos'],
            $this->regra->limiar,
            $this->regra->margem,
        );

        return [
            'servidor' => (hrtime(true) - $inicio) / 1e6,
            'chamada'  => (float) ($identificacao['tempos']['chamada'] ?? 0.0),
            'servico'  => (float) ($identificacao['tempos']['total'] ?? 0.0),
            'decisao'  => $decisao['decisao'],
        ];
    }

    /**
     * @return array{sucesso: bool, tipo: string, codigo: string, mensagem: string}
     */
    private function resultado(bool $sucesso, string $tipo, string $codigo, string $mensagem): array
    {
        return ['sucesso' => $sucesso, 'tipo' => $tipo, 'codigo' => $codigo, 'mensagem' => $mensagem];
    }
}

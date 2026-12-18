<?php

declare(strict_types=1);

namespace App\Services;

use App\Libraries\CofreFotos;
use App\Libraries\FotoRecusada;
use App\Models\FotoFacialModel;
use App\Models\PessoaModel;
use App\Reconhecimento\ImagemRecusada;
use App\Reconhecimento\MotorIndisponivel;
use App\Reconhecimento\MotorReconhecimento;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Shield\Entities\User;
use Config\CadastroRosto;
use Throwable;

/**
 * Cadastro de fotos de rosto.
 *
 * Cada imagem é conferida e regravada pelo cofre, analisada pelo motor e aceita só se passar nas
 * regras de qualidade. Nada do que o navegador mediu é confiado: o servidor refaz tudo. As fotos
 * de um cadastro entram juntas, numa transação, com um evento de auditoria por foto.
 *
 * @phpstan-import-type Analise from MotorReconhecimento
 * @phpstan-import-type VetorDaFoto from MotorReconhecimento
 *
 * @phpstan-type Avaliacao array{
 *     sucesso: bool, tipo: string, codigo: string, mensagem: string,
 *     aceita: bool, motivos: list<string>, qualidade: array<string, float|int>|null
 * }
 */
final class RostoService
{
    private const MODULO = 'faces';

    public function __construct(
        private readonly AuditoriaService $auditoria,
        private readonly BaseConnection $banco,
        private readonly CofreFotos $cofre,
        private readonly MotorReconhecimento $motor,
        private readonly CadastroRosto $regras,
    ) {
    }

    /**
     * Avalia uma imagem para a pré-visualização, sem gravar nada.
     *
     * @return Avaliacao
     */
    public function avaliar(string $conteudo): array
    {
        try {
            $analise = $this->motor->analisar($this->cofre->prepararImagem($conteudo)['imagem']);
        } catch (FotoRecusada | ImagemRecusada $erro) {
            return $this->resultado(false, 'validacao', $erro->codigo, $erro->getMessage()) + $this->semAvaliacao();
        } catch (MotorIndisponivel $erro) {
            return $this->motorIndisponivel($erro) + $this->semAvaliacao();
        }

        $motivos   = $this->motivosDeRecusa($analise);
        $avaliacao = ['aceita' => $motivos === [], 'motivos' => $motivos, 'qualidade' => $analise['qualidade']];

        if ($motivos !== []) {
            return $this->resultado(true, 'sucesso', 'FOTO_RECUSADA', $motivos[0]) + $avaliacao;
        }

        return $this->resultado(true, 'sucesso', 'FOTO_ACEITA', 'Foto boa para o cadastro.') + $avaliacao;
    }

    /**
     * Grava as fotos de um cadastro, todas ou nenhuma.
     *
     * @param list<string> $conteudos Imagens recebidas, na ordem da captura.
     * @param string       $origem    webcam ou celular.
     *
     * @return array{sucesso: bool, tipo: string, codigo: string, mensagem: string, fotos?: list<int>}
     */
    public function cadastrar(User $operador, int $pessoaId, array $conteudos, string $origem): array
    {
        $recusa = $this->conferirPedido($operador, $pessoaId, $conteudos, $origem);

        if ($recusa !== null) {
            return $recusa;
        }

        $preparadas = [];

        foreach ($conteudos as $posicao => $conteudo) {
            $preparada = $this->prepararFoto($conteudo, $posicao + 1);

            if (isset($preparada['sucesso'])) {
                return $preparada;
            }

            $preparadas[] = $preparada;
        }

        $vetores = $this->gravar($operador, $pessoaId, $preparadas, $origem);

        if ($vetores === null) {
            $mensagem = 'Não foi possível salvar as fotos. Tente de novo.';

            return $this->resultado(false, 'inesperado', 'ERRO_INESPERADO', $mensagem);
        }

        $this->enviarAoIndice($vetores);

        return $this->resultado(true, 'sucesso', 'FOTOS_CADASTRADAS', 'Fotos de rosto cadastradas.')
            + ['fotos' => array_column($vetores, 'foto_id')];
    }

    /**
     * Quantas fotos ativas a pessoa tem.
     */
    public function contarFotos(int $pessoaId): int
    {
        return model(FotoFacialModel::class, false)
            ->where('pessoa_id', $pessoaId)
            ->where('ativa', 1)
            ->countAllResults();
    }

    /**
     * Motivos, em português claro, para recusar a foto. Lista vazia: foto aceita.
     *
     * @param Analise $analise
     *
     * @return list<string>
     */
    public function motivosDeRecusa(array $analise): array
    {
        if ($analise['rostos'] === 0) {
            return ['Nenhum rosto encontrado na foto.'];
        }

        if ($analise['rostos'] > 1) {
            return ['Há mais de um rosto na foto. Só a pessoa cadastrada deve aparecer.'];
        }

        $q       = $analise['qualidade'] ?? [];
        $r       = $this->regras;
        $motivos = [];

        if ((float) ($analise['rosto']['confianca'] ?? 0) < $r->confiancaMinima) {
            $motivos[] = 'O rosto não aparece com clareza.';
        }

        if ((int) ($q['tamanho_rosto'] ?? 0) < $r->tamanhoMinimoRosto) {
            $motivos[] = 'O rosto está pequeno. Aproxime-se da câmera.';
        }

        if ((float) ($q['nitidez'] ?? 0) < $r->nitidezMinima) {
            $motivos[] = 'A foto está borrada. Fique parado e com boa luz.';
        }

        if (abs((float) ($q['rotacao_graus'] ?? 0)) > $r->rotacaoMaxima) {
            $motivos[] = 'A cabeça está inclinada. Deixe os olhos na horizontal.';
        }

        $vertical = (float) ($q['desvio_vertical'] ?? 0.5);

        if (
            abs((float) ($q['desvio_horizontal'] ?? 0)) > $r->desvioHorizontalMaximo
            || $vertical < $r->desvioVerticalMinimo
            || $vertical > $r->desvioVerticalMaximo
        ) {
            $motivos[] = 'Olhe de frente para a câmera.';
        }

        if ($analise['vetor'] === null) {
            $motivos[] = 'Não foi possível medir o rosto.';
        }

        return $motivos;
    }

    /**
     * @param list<string> $conteudos
     *
     * @return array{sucesso: bool, tipo: string, codigo: string, mensagem: string}|null
     */
    private function conferirPedido(User $operador, int $pessoaId, array $conteudos, string $origem): ?array
    {
        if (! $operador->can('faces.cadastrar')) {
            $mensagem = 'Você não tem permissão para cadastrar rostos.';

            return $this->resultado(false, 'permissao', 'SEM_PERMISSAO', $mensagem);
        }

        $pessoa = model(PessoaModel::class, false)->find($pessoaId);

        if (! is_array($pessoa)) {
            return $this->resultado(false, 'regra_negocio', 'PESSOA_INEXISTENTE', 'Pessoa não encontrada.');
        }

        if ($pessoa['situacao'] !== 'ativa') {
            $mensagem = 'Reative a pessoa antes de cadastrar o rosto.';

            return $this->resultado(false, 'regra_negocio', 'PESSOA_INATIVA', $mensagem);
        }

        if (count($conteudos) !== $this->regras->fotosPorCadastro || ! in_array($origem, ['webcam', 'celular'], true)) {
            $mensagem = 'Envie as ' . $this->regras->fotosPorCadastro . ' fotos capturadas.';

            return $this->resultado(false, 'validacao', 'FOTOS_INCOMPLETAS', $mensagem);
        }

        if ($this->contarFotos($pessoaId) + count($conteudos) > $this->regras->maximoFotosPorPessoa) {
            $mensagem = 'Esta pessoa já tem o máximo de fotos. Exclua alguma antes de cadastrar novas.';

            return $this->resultado(false, 'regra_negocio', 'LIMITE_DE_FOTOS', $mensagem);
        }

        return null;
    }

    /**
     * Imagem regravada e analisada, pronta para gravar; ou o resultado de recusa.
     *
     * @return array{imagem: string, hash: string, analise: Analise}|array{
     *     sucesso: bool, tipo: string, codigo: string, mensagem: string
     * }
     */
    private function prepararFoto(string $conteudo, int $numero): array
    {
        try {
            $preparada = $this->cofre->prepararImagem($conteudo);
            $analise   = $this->motor->analisar($preparada['imagem']);
        } catch (FotoRecusada | ImagemRecusada $erro) {
            return $this->resultado(false, 'validacao', $erro->codigo, 'Foto ' . $numero . ': ' . $erro->getMessage());
        } catch (MotorIndisponivel $erro) {
            return $this->motorIndisponivel($erro);
        }

        $motivos = $this->motivosDeRecusa($analise);

        if ($motivos !== []) {
            return $this->resultado(false, 'validacao', 'FOTO_RECUSADA', 'Foto ' . $numero . ': ' . $motivos[0]);
        }

        return ['imagem' => $preparada['imagem'], 'hash' => $preparada['hash'], 'analise' => $analise];
    }

    /**
     * Grava arquivos, linhas e auditoria. Se algo falhar, desfaz o banco e apaga os arquivos.
     *
     * @param list<array{imagem: string, hash: string, analise: Analise}> $preparadas
     *
     * @return list<VetorDaFoto>|null
     */
    private function gravar(User $operador, int $pessoaId, array $preparadas, string $origem): ?array
    {
        $arquivos = [];
        $vetores  = [];
        $fotos    = model(FotoFacialModel::class, false);

        $this->banco->transBegin();

        try {
            foreach ($preparadas as $preparada) {
                $arquivo    = $this->cofre->guardar($preparada['imagem']);
                $arquivos[] = $arquivo;
                $analise    = $preparada['analise'];

                $fotoId = (int) $fotos->insert([
                    'pessoa_id'   => $pessoaId,
                    'arquivo'     => $arquivo,
                    'hash_sha256' => $preparada['hash'],
                    'origem'      => $origem,
                    'qualidade'   => json_encode($analise['qualidade'], JSON_THROW_ON_ERROR),
                    'modelo'      => $analise['modelo'],
                    'vetor'       => (string) $analise['vetor'],
                    'ativa'       => 1,
                    'created_by'  => (int) $operador->id,
                ]);

                $this->registrar($operador, $fotoId, 'Foto de rosto cadastrada (' . $origem . ').');

                $vetores[] = [
                    'foto_id'   => $fotoId,
                    'pessoa_id' => $pessoaId,
                    'modelo'    => $analise['modelo'],
                    'vetor'     => (string) $analise['vetor'],
                ];
            }

            $this->banco->transCommit();
        } catch (Throwable $erro) {
            $this->banco->transRollback();
            array_map($this->cofre->apagar(...), $arquivos);
            log_message('error', 'Falha ao gravar fotos de rosto: {mensagem}', ['mensagem' => $erro->getMessage()]);

            return null;
        }

        return $vetores;
    }

    /**
     * O cadastro já está salvo; se o motor não responder agora, facial:sincronizar acerta depois.
     *
     * @param list<VetorDaFoto> $vetores
     */
    private function enviarAoIndice(array $vetores): void
    {
        try {
            $this->motor->adicionarAoIndice($vetores);
        } catch (MotorIndisponivel $erro) {
            log_message('warning', 'Fotos salvas fora do índice até a próxima sincronização: {mensagem}', [
                'mensagem' => $erro->getMessage(),
            ]);
        }
    }

    private function registrar(User $operador, int $fotoId, string $descricao): void
    {
        $this->auditoria->registrar([
            'modulo'        => self::MODULO,
            'usuario_id'    => (int) $operador->id,
            'acao'          => 'cadastrar',
            'entidade_tipo' => 'foto_facial',
            'entidade_id'   => $fotoId,
            'descricao'     => $descricao,
            'resultado'     => 'concluida',
        ]);
    }

    /**
     * @return array{sucesso: bool, tipo: string, codigo: string, mensagem: string}
     */
    private function motorIndisponivel(MotorIndisponivel $erro): array
    {
        log_message('error', 'Cadastro de rosto sem serviço facial: {mensagem}', ['mensagem' => $erro->getMessage()]);

        return $this->resultado(
            false,
            'inesperado',
            'SERVICO_INDISPONIVEL',
            'O reconhecimento facial está fora do ar. Tente de novo em alguns minutos.',
        );
    }

    /**
     * @return array{aceita: bool, motivos: list<string>, qualidade: null}
     */
    private function semAvaliacao(): array
    {
        return ['aceita' => false, 'motivos' => [], 'qualidade' => null];
    }

    /**
     * @return array{sucesso: bool, tipo: string, codigo: string, mensagem: string}
     */
    private function resultado(bool $sucesso, string $tipo, string $codigo, string $mensagem): array
    {
        return ['sucesso' => $sucesso, 'tipo' => $tipo, 'codigo' => $codigo, 'mensagem' => $mensagem];
    }
}

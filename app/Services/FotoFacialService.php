<?php

declare(strict_types=1);

namespace App\Services;

use App\Libraries\CofreFotos;
use App\Models\FotoFacialModel;
use App\Models\PessoaModel;
use App\Reconhecimento\MotorIndisponivel;
use App\Reconhecimento\MotorReconhecimento;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Shield\Entities\User;
use RuntimeException;
use Throwable;

/**
 * Consulta e exclusão das fotos de rosto, e exclusão da pessoa.
 *
 * Toda exclusão apaga de fato o arquivo e o vetor (a LGPD exige; não há exclusão lógica de fotos),
 * registra um evento de auditoria por foto na mesma transação e retira os vetores do índice do
 * serviço facial. Ver uma foto também é auditado.
 */
final class FotoFacialService
{
    private const MODULO = 'faces';

    public function __construct(
        private readonly AuditoriaService $auditoria,
        private readonly BaseConnection $banco,
        private readonly CofreFotos $cofre,
        private readonly MotorReconhecimento $motor,
    ) {
    }

    /**
     * Fotos da pessoa, sem o arquivo nem o vetor, das mais novas para as mais antigas.
     *
     * @return list<array{id: int, origem: string, modelo: string, ativa: bool, qualidade: array<string, mixed>,
     *     created_at: string}>
     */
    public function listarFotos(int $pessoaId): array
    {
        $fotos = model(FotoFacialModel::class, false)
            ->select('id, origem, modelo, ativa, qualidade, created_at')
            ->where('pessoa_id', $pessoaId)
            ->orderBy('id', 'DESC')
            ->findAll();

        return array_map(static fn (array $foto): array => [
            'id'         => (int) $foto['id'],
            'origem'     => (string) $foto['origem'],
            'modelo'     => (string) $foto['modelo'],
            'ativa'      => (bool) $foto['ativa'],
            'qualidade'  => (array) json_decode((string) $foto['qualidade'], true),
            'created_at' => (string) $foto['created_at'],
        ], $fotos);
    }

    /**
     * A imagem de uma foto da pessoa, decifrada só para exibir. Cada visualização é auditada.
     *
     * @return array{sucesso: bool, tipo: string, codigo: string, mensagem: string, imagem?: string}
     */
    public function lerFoto(User $operador, int $pessoaId, int $fotoId): array
    {
        if (! $operador->can('faces.consultar')) {
            return $this->semPermissao('Você não tem permissão para ver fotos de rosto.');
        }

        $foto = $this->fotoDaPessoa($pessoaId, $fotoId);

        if ($foto === null) {
            return $this->resultado(false, 'regra_negocio', 'FOTO_NAO_ENCONTRADA', 'Foto não encontrada.');
        }

        try {
            $imagem = $this->cofre->ler($foto['arquivo']);
            $this->registrar($operador, 'visualizar', $fotoId, 'Foto de rosto visualizada.');
        } catch (Throwable $erro) {
            log_message('error', 'Falha ao abrir a foto {id}: {mensagem}', [
                'id'       => $fotoId,
                'mensagem' => $erro->getMessage(),
            ]);

            return $this->resultado(false, 'inesperado', 'ERRO_INESPERADO', 'Não foi possível abrir a foto.');
        }

        return $this->resultado(true, 'sucesso', 'FOTO_LIDA', 'Foto lida.') + ['imagem' => $imagem];
    }

    /**
     * Exclui uma foto da pessoa ou, sem $fotoId, todas as fotos dela.
     *
     * @return array{sucesso: bool, tipo: string, codigo: string, mensagem: string}
     */
    public function excluirFotos(User $operador, int $pessoaId, ?int $fotoId = null): array
    {
        if (! $operador->can('faces.excluir')) {
            return $this->semPermissao('Você não tem permissão para excluir fotos de rosto.');
        }

        $fotos = $this->fotosParaExcluir($pessoaId, $fotoId);

        if ($fotos === []) {
            return $this->resultado(false, 'regra_negocio', 'FOTO_NAO_ENCONTRADA', 'Nenhuma foto para excluir.');
        }

        $excluiu = $this->executar(function () use ($operador, $fotos): void {
            $this->apagarFotos($operador, $fotos);
        });

        if (! $excluiu) {
            return $this->resultado(false, 'inesperado', 'ERRO_INESPERADO', 'Não foi possível excluir. Tente de novo.');
        }

        $this->retirarDoIndice($fotoId === null ? $pessoaId : null, array_column($fotos, 'id'));

        $mensagem = count($fotos) === 1 ? 'Foto de rosto excluída.' : count($fotos) . ' fotos de rosto excluídas.';

        return $this->resultado(true, 'sucesso', 'FOTOS_EXCLUIDAS', $mensagem);
    }

    /**
     * Exclui a pessoa: apaga de fato as fotos e os vetores e tira a pessoa das listas.
     *
     * O cadastro da pessoa usa exclusão lógica, como as demais tabelas administrativas; os dados
     * faciais não ficam em lugar nenhum.
     *
     * @return array{sucesso: bool, tipo: string, codigo: string, mensagem: string}
     */
    public function excluirPessoa(User $operador, int $pessoaId): array
    {
        if (! $operador->can('pessoas.editar') || ! $operador->can('faces.excluir')) {
            return $this->semPermissao('Você não tem permissão para excluir pessoas.');
        }

        if (model(PessoaModel::class, false)->find($pessoaId) === null) {
            return $this->resultado(false, 'regra_negocio', 'PESSOA_NAO_ENCONTRADA', 'Pessoa não encontrada.');
        }

        $fotos   = $this->fotosParaExcluir($pessoaId, null);
        $excluiu = $this->executar(function () use ($operador, $pessoaId, $fotos): void {
            if (! model(PessoaModel::class, false)->delete($pessoaId)) {
                throw new RuntimeException('Pessoa não excluída.');
            }

            $this->auditoria->registrar([
                'modulo'        => 'pessoas',
                'usuario_id'    => (int) $operador->id,
                'acao'          => 'excluir',
                'entidade_tipo' => 'pessoa',
                'entidade_id'   => $pessoaId,
                'descricao'     => 'Pessoa excluída, com ' . count($fotos) . ' foto(s) de rosto.',
                'resultado'     => 'concluida',
            ]);

            $this->apagarFotos($operador, $fotos);
        });

        if (! $excluiu) {
            return $this->resultado(false, 'inesperado', 'ERRO_INESPERADO', 'Não foi possível excluir. Tente de novo.');
        }

        $this->retirarDoIndice($pessoaId, array_column($fotos, 'id'));

        return $this->resultado(true, 'sucesso', 'PESSOA_EXCLUIDA', 'Pessoa excluída, com as fotos de rosto.');
    }

    /**
     * Apaga as linhas, audita cada foto e, por último, os arquivos: se um arquivo não puder ser
     * apagado, a transação inteira é desfeita e nada fica pela metade no banco.
     *
     * @param list<array{id: int, arquivo: string}> $fotos
     */
    private function apagarFotos(User $operador, array $fotos): void
    {
        if ($fotos === []) {
            return;
        }

        model(FotoFacialModel::class, false)->delete(array_column($fotos, 'id'));

        foreach ($fotos as $foto) {
            $this->registrar($operador, 'excluir', $foto['id'], 'Foto de rosto e vetor excluídos.');
        }

        foreach ($fotos as $foto) {
            if (! $this->cofre->apagar($foto['arquivo'])) {
                throw new RuntimeException('Arquivo da foto ' . $foto['id'] . ' não pôde ser apagado.');
            }
        }
    }

    /**
     * Já apagado no banco; se o motor não responder agora, a próxima conferência do índice acerta.
     *
     * @param list<int> $fotoIds
     */
    private function retirarDoIndice(?int $pessoaId, array $fotoIds): void
    {
        if ($fotoIds === []) {
            return;
        }

        try {
            $this->motor->removerDoIndice($pessoaId, $fotoIds);
        } catch (MotorIndisponivel $erro) {
            cache()->delete(IndiceFacialService::CHAVE_CONFERENCIA);
            log_message('warning', 'Vetores excluídos ainda no índice até a próxima sincronização: {mensagem}', [
                'mensagem' => $erro->getMessage(),
            ]);
        }
    }

    /**
     * @return list<array{id: int, arquivo: string}>
     */
    private function fotosParaExcluir(int $pessoaId, ?int $fotoId): array
    {
        $consulta = model(FotoFacialModel::class, false)->select('id, arquivo')->where('pessoa_id', $pessoaId);

        if ($fotoId !== null) {
            $consulta->where('id', $fotoId);
        }

        return array_map(
            static fn (array $foto): array => ['id' => (int) $foto['id'], 'arquivo' => (string) $foto['arquivo']],
            $consulta->findAll(),
        );
    }

    /**
     * @return array{id: int, arquivo: string}|null
     */
    private function fotoDaPessoa(int $pessoaId, int $fotoId): ?array
    {
        return $this->fotosParaExcluir($pessoaId, $fotoId)[0] ?? null;
    }

    private function executar(callable $operacao): bool
    {
        $this->banco->transBegin();

        try {
            $operacao();
            $this->banco->transCommit();
        } catch (Throwable $erro) {
            $this->banco->transRollback();
            log_message('error', 'Falha na exclusão de dados faciais: {mensagem}', ['mensagem' => $erro->getMessage()]);

            return false;
        }

        return true;
    }

    private function registrar(User $operador, string $acao, int $fotoId, string $descricao): void
    {
        $this->auditoria->registrar([
            'modulo'        => self::MODULO,
            'usuario_id'    => (int) $operador->id,
            'acao'          => $acao,
            'entidade_tipo' => 'foto_facial',
            'entidade_id'   => $fotoId,
            'descricao'     => $descricao,
            'resultado'     => 'concluida',
        ]);
    }

    /**
     * @return array{sucesso: bool, tipo: string, codigo: string, mensagem: string}
     */
    private function semPermissao(string $mensagem): array
    {
        return $this->resultado(false, 'permissao', 'SEM_PERMISSAO', $mensagem);
    }

    /**
     * @return array{sucesso: bool, tipo: string, codigo: string, mensagem: string}
     */
    private function resultado(bool $sucesso, string $tipo, string $codigo, string $mensagem): array
    {
        return ['sucesso' => $sucesso, 'tipo' => $tipo, 'codigo' => $codigo, 'mensagem' => $mensagem];
    }
}

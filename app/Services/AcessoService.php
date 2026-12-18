<?php

declare(strict_types=1);

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use Throwable;

/**
 * Administração de acessos das contas (permissão acessos.administrar): grupos, desativação,
 * reativação e nova senha temporária. Cada operação confere a permissão de novo, recusa a própria
 * conta do operador, nunca deixa o sistema sem superadmin ativo e entra na auditoria.
 */
final class AcessoService
{
    private const MODULO            = 'contas';
    private const PERMISSAO         = 'acessos.administrar';
    private const GRUPO_SUPERIOR    = 'superadmin';
    private const MENSAGEM_BLOQUEIO = 'Conta desativada. Procure a administração do sistema.';

    private const MENSAGENS_SUCESSO = [
        'alterar_grupos' => 'Grupos alterados.',
        'desativar'      => 'Conta desativada.',
        'reativar'       => 'Conta reativada.',
        'gerar_senha'    => 'Senha temporária gerada.',
    ];

    /**
     * Motivo da recusa => [tipo, mensagem ao usuário].
     */
    private const RECUSAS = [
        'SEM_PERMISSAO'     => ['permissao', 'Você não tem permissão para administrar acessos.'],
        'CONTA_PROPRIA'     => ['regra_negocio', 'Você não pode alterar o acesso da sua própria conta.'],
        'CONTA_INEXISTENTE' => ['validacao', 'Conta não encontrada.'],
        'GRUPOS_INVALIDOS'  => ['validacao', 'Escolha ao menos um grupo válido.'],
        'SEM_ALTERACAO'     => ['validacao', 'Os grupos já eram esses. Nada mudou.'],
        'JA_INATIVA'        => ['regra_negocio', 'A conta já está desativada.'],
        'JA_ATIVA'          => ['regra_negocio', 'A conta já está ativa.'],
        'ULTIMO_SUPERADMIN' => ['regra_negocio', 'O sistema precisa de ao menos um superadministrador ativo.'],
        'ERRO_INESPERADO'   => ['inesperado', 'Não foi possível concluir. Tente de novo.'],
    ];

    public function __construct(
        private readonly AuditoriaService $auditoria,
        private readonly ContaService $contas,
        private readonly BaseConnection $banco,
    ) {
    }

    /**
     * @param list<string> $grupos Nomes dos grupos (chaves de AuthGroups::$groups).
     *
     * @return array{sucesso: bool, tipo: string, codigo: string, mensagem: string}
     */
    public function alterarGrupos(User $operador, int $contaId, array $grupos): array
    {
        $grupos = array_values(array_unique($grupos));
        $conta  = $this->contaAlvo($operador, $contaId, $recusa);

        if ($conta === null) {
            return $recusa;
        }

        $rotulos = $this->contas->rotulosDosGrupos();

        if ($grupos === [] || array_diff($grupos, array_keys($rotulos)) !== []) {
            return $this->recusar('GRUPOS_INVALIDOS');
        }

        $atuais = $conta->getGroups() ?? [];
        sort($atuais);
        sort($grupos);

        if ($atuais === $grupos) {
            return $this->recusar('SEM_ALTERACAO');
        }

        $perdeSuperadmin = in_array(self::GRUPO_SUPERIOR, $atuais, true)
            && ! in_array(self::GRUPO_SUPERIOR, $grupos, true);

        if ($perdeSuperadmin && $this->ultimoSuperadminAtivo($conta)) {
            return $this->recusar('ULTIMO_SUPERADMIN');
        }

        $titulos   = array_map(static fn (string $grupo): string => $rotulos[$grupo], $grupos);
        $descricao = 'Grupos da conta alterados para: ' . implode(', ', $titulos) . '.';
        $alteracao = static function () use ($conta, $grupos): void {
            $conta->syncGroups(...$grupos);
        };

        return $this->executar($operador, $conta, 'alterar_grupos', $descricao, $alteracao);
    }

    /**
     * Desativa a conta: deixa de entrar e, se estiver logada, sai na próxima página que abrir.
     *
     * @return array{sucesso: bool, tipo: string, codigo: string, mensagem: string}
     */
    public function desativar(User $operador, int $contaId): array
    {
        $conta = $this->contaAlvo($operador, $contaId, $recusa);

        if ($conta === null) {
            return $recusa;
        }

        if (! $conta->active) {
            return $this->recusar('JA_INATIVA');
        }

        if ($conta->inGroup(self::GRUPO_SUPERIOR) && $this->ultimoSuperadminAtivo($conta)) {
            return $this->recusar('ULTIMO_SUPERADMIN');
        }

        $alteracao = static function () use ($conta): void {
            $conta->active = false;
            $conta->ban(self::MENSAGEM_BLOQUEIO);
        };

        return $this->executar($operador, $conta, 'desativar', 'Conta desativada.', $alteracao);
    }

    /**
     * @return array{sucesso: bool, tipo: string, codigo: string, mensagem: string}
     */
    public function reativar(User $operador, int $contaId): array
    {
        $conta = $this->contaAlvo($operador, $contaId, $recusa);

        if ($conta === null) {
            return $recusa;
        }

        if ($conta->active && ! $conta->isBanned()) {
            return $this->recusar('JA_ATIVA');
        }

        $alteracao = static function () use ($conta): void {
            $conta->active = true;
            $conta->unBan();
        };

        return $this->executar($operador, $conta, 'reativar', 'Conta reativada.', $alteracao);
    }

    /**
     * Troca a senha por uma temporária, que a pessoa precisa trocar no próximo acesso.
     * Sessões abertas da conta ficam presas na troca de senha, que pede a senha temporária.
     *
     * @return array{
     *     sucesso: bool, tipo: string, codigo: string, mensagem: string, senhaTemporaria?: string
     * }
     */
    public function gerarNovaSenha(User $operador, int $contaId): array
    {
        $conta = $this->contaAlvo($operador, $contaId, $recusa);

        if ($conta === null) {
            return $recusa;
        }

        $senhaTemporaria = $this->contas->gerarSenhaTemporaria();
        $descricao       = 'Senha temporária gerada para a conta.';

        $alteracao       = static function () use ($conta, $senhaTemporaria): void {
            $conta->setPassword($senhaTemporaria);
            model(UserModel::class, false)->save($conta);
            $conta->forcePasswordReset();
        };

        $resultado = $this->executar($operador, $conta, 'gerar_senha', $descricao, $alteracao);

        return $resultado['sucesso'] ? $resultado + ['senhaTemporaria' => $senhaTemporaria] : $resultado;
    }

    /**
     * A conta que vai ser alterada, ou null com o motivo da recusa em $recusa.
     *
     * @param array{sucesso: bool, tipo: string, codigo: string, mensagem: string}|null $recusa
     *
     * @param-out array{sucesso: bool, tipo: string, codigo: string, mensagem: string} $recusa
     */
    private function contaAlvo(User $operador, int $contaId, ?array &$recusa): ?User
    {
        $recusa = $this->recusar('ERRO_INESPERADO');

        if (! $operador->can(self::PERMISSAO)) {
            $recusa = $this->recusar('SEM_PERMISSAO');

            return null;
        }

        if ($contaId === (int) $operador->id) {
            $recusa = $this->recusar('CONTA_PROPRIA');

            return null;
        }

        $conta = model(UserModel::class, false)->findById($contaId);

        if (! $conta instanceof User) {
            $recusa = $this->recusar('CONTA_INEXISTENTE');

            return null;
        }

        return $conta;
    }

    /**
     * Se a conta é o único superadmin ativo (sem contar ela, não sobra nenhum).
     */
    private function ultimoSuperadminAtivo(User $conta): bool
    {
        $outros = $this->banco->table('auth_groups_users')
            ->join('users', 'users.id = auth_groups_users.user_id')
            ->where('auth_groups_users.group', self::GRUPO_SUPERIOR)
            ->where('users.active', 1)
            ->where('users.status', null)
            ->where('users.deleted_at', null)
            ->where('users.id !=', (int) $conta->id)
            ->countAllResults();

        return $outros === 0;
    }

    /**
     * @return array{sucesso: bool, tipo: string, codigo: string, mensagem: string}
     */
    private function recusar(string $codigo): array
    {
        [$tipo, $mensagem] = self::RECUSAS[$codigo];

        return $this->resultado(false, $tipo, $codigo, $mensagem);
    }

    /**
     * Roda a alteração e o registro na auditoria na mesma transação.
     *
     * @param callable(): void $alteracao
     *
     * @return array{sucesso: bool, tipo: string, codigo: string, mensagem: string}
     */
    private function executar(User $operador, User $conta, string $acao, string $descricao, callable $alteracao): array
    {
        $this->banco->transBegin();

        try {
            $alteracao();

            $this->auditoria->registrar([
                'modulo'        => self::MODULO,
                'usuario_id'    => (int) $operador->id,
                'acao'          => $acao,
                'entidade_tipo' => 'conta',
                'entidade_id'   => (int) $conta->id,
                'descricao'     => $descricao,
                'resultado'     => 'concluida',
            ]);

            $this->banco->transCommit();
        } catch (Throwable $erro) {
            $this->banco->transRollback();
            log_message('error', 'Falha em {acao} na conta {id}: {mensagem}', [
                'acao'     => $acao,
                'id'       => $conta->id,
                'mensagem' => $erro->getMessage(),
            ]);

            return $this->recusar('ERRO_INESPERADO');
        }

        $mensagem = self::MENSAGENS_SUCESSO[$acao] ?? 'Alteração salva.';

        return $this->resultado(true, 'sucesso', strtoupper($acao), $mensagem);
    }

    /**
     * @return array{sucesso: bool, tipo: string, codigo: string, mensagem: string}
     */
    private function resultado(bool $sucesso, string $tipo, string $codigo, string $mensagem): array
    {
        return ['sucesso' => $sucesso, 'tipo' => $tipo, 'codigo' => $codigo, 'mensagem' => $mensagem];
    }
}

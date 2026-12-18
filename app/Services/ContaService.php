<?php

declare(strict_types=1);

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Shield\Authentication\Passwords;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\I18n\Time;
use CodeIgniter\Pager\Pager;
use CodeIgniter\Shield\Authentication\Authenticators\Session;
use CodeIgniter\Shield\Models\UserIdentityModel;
use CodeIgniter\Shield\Models\UserModel;
use RuntimeException;
use Throwable;

/**
 * Regras das contas de usuário (Shield). Cada alteração entra na auditoria, na mesma transação.
 * A descrição da auditoria nunca traz senha, e-mail ou outro dado pessoal.
 */
final class ContaService
{
    private const MODULO = 'contas';

    public const SITUACOES = ['ativas' => 'Ativas', 'inativas' => 'Inativas', 'todas' => 'Todas'];

    /**
     * Letras e números sem os que se confundem ao ler ou digitar (0/O, 1/l/I).
     */
    private const ALFABETO_SENHA = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function __construct(
        private readonly AuditoriaService $auditoria,
        private readonly BaseConnection $banco,
        private readonly Passwords $senhas,
    ) {
    }

    /**
     * Troca a senha da própria conta e encerra a troca obrigatória, se houver.
     * A força da nova senha é conferida antes, na validação (strong_password do Shield).
     *
     * @return array{sucesso: bool, tipo: string, codigo: string, mensagem: string}
     */
    public function trocarPropriaSenha(User $conta, string $senhaAtual, string $novaSenha): array
    {
        $hashAtual = (string) $conta->password_hash;

        if (! $this->senhas->verify($senhaAtual, $hashAtual)) {
            $descricao = 'Troca da própria senha recusada: senha atual incorreta.';
            $this->registrar($conta, 'alterar_senha', $descricao, 'recusada');

            return $this->resultado(false, 'validacao', 'SENHA_ATUAL_INCORRETA', 'A senha atual não confere.');
        }

        if ($this->senhas->verify($novaSenha, $hashAtual)) {
            $mensagem = 'A nova senha precisa ser diferente da atual.';

            return $this->resultado(false, 'validacao', 'SENHA_REPETIDA', $mensagem);
        }

        $this->banco->transBegin();

        try {
            $conta->setPassword($novaSenha);
            model(UserModel::class)->save($conta);
            $conta->undoForcePasswordReset();
            $this->registrar($conta, 'alterar_senha', 'Senha da própria conta alterada.', 'concluida');
            $this->banco->transCommit();
        } catch (Throwable $erro) {
            $this->banco->transRollback();
            log_message('error', 'Falha ao trocar a senha da conta {id}: {mensagem}', [
                'id'       => $conta->id,
                'mensagem' => $erro->getMessage(),
            ]);

            $mensagem = 'Não foi possível trocar a senha. Tente de novo.';

            return $this->resultado(false, 'inesperado', 'ERRO_INESPERADO', $mensagem);
        }

        return $this->resultado(true, 'sucesso', 'SENHA_ALTERADA', 'Senha alterada.');
    }

    /**
     * Cria uma conta ativa, só no grupo padrão (sem permissões), com senha temporária que a pessoa
     * troca no primeiro login. Quem cria contas não escolhe grupos: isso é de acessos.administrar.
     *
     * @param array{username: string, email: string} $dados Já validados e em minúsculas.
     *
     * @return array{
     *     sucesso: bool, tipo: string, codigo: string, mensagem: string,
     *     contaId?: int, senhaTemporaria?: string
     * }
     */
    public function criarConta(User $operador, array $dados): array
    {
        if (! $operador->can('contas.criar')) {
            return $this->resultado(false, 'permissao', 'SEM_PERMISSAO', 'Você não tem permissão para criar contas.');
        }

        $senhaTemporaria = $this->gerarSenhaTemporaria();
        $usuarios        = model(UserModel::class, false);

        $this->banco->transBegin();

        try {
            $usuarios->save(new User([
                'username' => $dados['username'],
                'email'    => $dados['email'],
                'password' => $senhaTemporaria,
                'active'   => true,
            ]));

            $conta = $usuarios->findById($usuarios->getInsertID());

            if (! $conta instanceof User) {
                throw new RuntimeException('Conta recém-criada não encontrada.');
            }

            $usuarios->addToDefaultGroup($conta);
            $conta->forcePasswordReset();

            $this->auditoria->registrar([
                'modulo'        => self::MODULO,
                'usuario_id'    => (int) $operador->id,
                'acao'          => 'criar',
                'entidade_tipo' => 'conta',
                'entidade_id'   => (int) $conta->id,
                'descricao'     => 'Conta criada no grupo padrão, com senha temporária.',
                'resultado'     => 'concluida',
            ]);

            $this->banco->transCommit();
        } catch (Throwable $erro) {
            $this->banco->transRollback();
            log_message('error', 'Falha ao criar conta: {mensagem}', ['mensagem' => $erro->getMessage()]);

            $mensagem = 'Não foi possível criar a conta. Tente de novo.';

            return $this->resultado(false, 'inesperado', 'ERRO_INESPERADO', $mensagem);
        }

        return $this->resultado(true, 'sucesso', 'CONTA_CRIADA', 'Conta criada.') + [
            'contaId'         => (int) $conta->id,
            'senhaTemporaria' => $senhaTemporaria,
        ];
    }

    /**
     * 20 caracteres aleatórios em 4 blocos (ex.: Kx7p-9Rmq-...), cerca de 110 bits.
     */
    public function gerarSenhaTemporaria(): string
    {
        $ultimo = strlen(self::ALFABETO_SENHA) - 1;
        $blocos = [];

        for ($bloco = 0; $bloco < 4; $bloco++) {
            $texto = '';

            for ($posicao = 0; $posicao < 5; $posicao++) {
                $texto .= self::ALFABETO_SENHA[random_int(0, $ultimo)];
            }

            $blocos[] = $texto;
        }

        return implode('-', $blocos);
    }

    /**
     * Uma página de contas, com e-mail e grupos carregados de uma vez (sem consulta por conta).
     *
     * @param array{pesquisa?: string, situacao?: string} $filtros Já validados.
     *
     * @return array{contas: list<array<string, mixed>>, paginador: Pager}
     */
    public function listarContas(array $filtros, int $porPagina = 25): array
    {
        $usuarios = model(UserModel::class, false);
        $situacao = $filtros['situacao'] ?? 'ativas';

        if ($situacao !== 'todas') {
            $usuarios->where('active', $situacao === 'ativas' ? 1 : 0);
        }

        $this->filtrarPorPesquisa($usuarios, $filtros['pesquisa'] ?? '');

        $contas = $usuarios->withIdentities()->withGroups()->orderBy('username')->paginate($porPagina);

        $rotulos = $this->rotulosDosGrupos();

        return [
            'contas'    => array_map(fn (User $conta): array => $this->resumirConta($conta, $rotulos), $contas),
            'paginador' => $usuarios->pager,
        ];
    }

    /**
     * Resumo de uma conta para as telas, ou null se não existir.
     *
     * @return array{
     *     id: int, username: string, email: string, grupos: list<string>, ativa: bool, ultimoAcesso: string
     * }|null
     */
    public function buscarResumo(int $contaId): ?array
    {
        $conta = model(UserModel::class, false)->findById($contaId);

        return $conta instanceof User ? $this->resumirConta($conta, $this->rotulosDosGrupos()) : null;
    }

    /**
     * Nomes dos grupos da conta (chaves de AuthGroups::$groups).
     *
     * @return list<string>
     */
    public function gruposDaConta(int $contaId): array
    {
        $conta = model(UserModel::class, false)->findById($contaId);

        return $conta instanceof User ? array_values($conta->getGroups() ?? []) : [];
    }

    /**
     * Pesquisa por parte do nome de usuário ou do e-mail, com % e _ tratados como texto.
     */
    private function filtrarPorPesquisa(UserModel $usuarios, string $pesquisa): void
    {
        if ($pesquisa === '') {
            return;
        }

        $escape   = $this->banco->likeEscapeChar;
        $pesquisa = str_replace([$escape, '%', '_'], [$escape . $escape, $escape . '%', $escape . '_'], $pesquisa);

        $porEmail = model(UserIdentityModel::class, false)->builder()
            ->select('user_id')
            ->where('type', Session::ID_TYPE_EMAIL_PASSWORD)
            ->like('secret', $pesquisa, 'both', null, true);

        $usuarios->groupStart()
            ->like('username', $pesquisa, 'both', null, true)
            ->orWhereIn('id', $porEmail)
            ->groupEnd();
    }

    /**
     * @return array<string, string> Nome do grupo => título em português.
     */
    public function rotulosDosGrupos(): array
    {
        return array_map(
            static fn (array $grupo): string => (string) ($grupo['title'] ?? ''),
            config('AuthGroups')->groups,
        );
    }

    /**
     * @param array<string, string> $rotulos
     *
     * @return array{id: int, username: string, email: string, grupos: list<string>, ativa: bool, ultimoAcesso: string}
     */
    private function resumirConta(User $conta, array $rotulos): array
    {
        $ultimoAcesso = $conta->last_active;

        return [
            'id'           => (int) $conta->id,
            'username'     => (string) $conta->username,
            'email'        => (string) $conta->email,
            'grupos'       => array_values(array_map(
                static fn (string $grupo): string => (string) ($rotulos[$grupo] ?? $grupo),
                $conta->getGroups() ?? [],
            )),
            'ativa'        => (bool) $conta->active,
            'ultimoAcesso' => $ultimoAcesso instanceof Time ? $ultimoAcesso->format('d/m/Y H:i') : '',
        ];
    }

    private function registrar(User $conta, string $acao, string $descricao, string $resultado): void
    {
        $this->auditoria->registrar([
            'modulo'        => self::MODULO,
            'usuario_id'    => (int) $conta->id,
            'acao'          => $acao,
            'entidade_tipo' => 'conta',
            'entidade_id'   => (int) $conta->id,
            'descricao'     => $descricao,
            'resultado'     => $resultado,
        ]);
    }

    /**
     * @return array{sucesso: bool, tipo: string, codigo: string, mensagem: string}
     */
    private function resultado(bool $sucesso, string $tipo, string $codigo, string $mensagem): array
    {
        return ['sucesso' => $sucesso, 'tipo' => $tipo, 'codigo' => $codigo, 'mensagem' => $mensagem];
    }
}

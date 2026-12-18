<?php

declare(strict_types=1);

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Authentication\Passwords;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Entities\UserIdentity;
use CodeIgniter\Shield\Models\UserIdentityModel;
use CodeIgniter\Shield\Models\UserModel;
use Throwable;

/**
 * Recuperação de senha por link enviado ao e-mail da conta.
 *
 * - O link vale por 1 hora e só uma vez; um pedido novo invalida o anterior.
 * - No banco fica só o hash SHA-256 do token: quem lê o banco não consegue usar o link.
 * - A resposta ao pedido é sempre a mesma, exista a conta ou não.
 * - Só contas ativas e não bloqueadas recebem e usam o link.
 */
final class RecuperacaoSenhaService
{
    public const TIPO_IDENTIDADE = 'recuperacao_senha';

    private const MODULO   = 'contas';
    private const VALIDADE = HOUR;

    public function __construct(
        private readonly AuditoriaService $auditoria,
        private readonly CorreioService $correio,
        private readonly BaseConnection $banco,
        private readonly Passwords $senhas,
    ) {
    }

    /**
     * Envia o link se houver conta ativa com o e-mail. Não diz a quem chama se havia conta.
     */
    public function solicitar(string $email): void
    {
        $conta = model(UserModel::class, false)->findByCredentials(['email' => $email]);

        if (! $conta instanceof User || ! $this->podeRecuperar($conta)) {
            return;
        }

        $token = bin2hex(random_bytes(32));

        $this->banco->transBegin();

        try {
            $identidades = model(UserIdentityModel::class, false);
            $identidades->deleteIdentitiesByType($conta, self::TIPO_IDENTIDADE);
            $identidades->insert([
                'user_id' => $conta->id,
                'type'    => self::TIPO_IDENTIDADE,
                'name'    => 'recuperacao',
                'secret'  => $this->hashDoToken($token),
                'expires' => Time::now()->addSeconds(self::VALIDADE)->format('Y-m-d H:i:s'),
            ]);

            $this->registrar($conta, null, 'solicitar_recuperacao', 'Recuperação de senha solicitada.');
            $this->banco->transCommit();
        } catch (Throwable $erro) {
            $this->banco->transRollback();
            log_message('error', 'Falha ao preparar a recuperação de senha: {mensagem}', [
                'mensagem' => $erro->getMessage(),
            ]);

            return;
        }

        $this->correio->enviar((string) $conta->email, 'Recuperação de senha', 'recuperacao_senha/email', [
            'link' => url_to('senha.redefinir', $token),
        ]);
    }

    /**
     * A conta dona de um link válido, ou null se o link não existe, expirou ou a conta não pode usá-lo.
     */
    public function contaDoToken(string $token): ?User
    {
        if (preg_match('/\A[0-9a-f]{64}\z/', $token) !== 1) {
            return null;
        }

        $identidade = model(UserIdentityModel::class, false)
            ->getIdentityBySecret(self::TIPO_IDENTIDADE, $this->hashDoToken($token));

        $valida = $identidade instanceof UserIdentity
            && $identidade->expires !== null
            && ! $identidade->expires->isBefore(Time::now());

        if (! $valida) {
            return null;
        }

        $conta = model(UserModel::class, false)->findById($identidade->user_id);

        return $conta instanceof User && $this->podeRecuperar($conta) ? $conta : null;
    }

    /**
     * Define a nova senha pelo link e o invalida. A força da senha é conferida aqui, com a conta
     * (sem login, a regra de validação não sabe de quem é a senha).
     *
     * @return array{sucesso: bool, tipo: string, codigo: string, mensagem: string}
     */
    public function redefinir(string $token, string $novaSenha): array
    {
        $conta = $this->contaDoToken($token);

        if ($conta === null) {
            return $this->resultado(false, 'validacao', 'LINK_INVALIDO', 'Este link não vale mais. Peça um novo.');
        }

        $forca = $this->senhas->check($novaSenha, $conta);

        if (! $forca->isOK()) {
            return $this->resultado(false, 'validacao', 'SENHA_FRACA', (string) $forca->reason());
        }

        $this->banco->transBegin();

        try {
            $conta->setPassword($novaSenha);
            model(UserModel::class, false)->save($conta);
            model(UserIdentityModel::class, false)->deleteIdentitiesByType($conta, self::TIPO_IDENTIDADE);
            $conta->undoForcePasswordReset();

            $descricao = 'Senha redefinida pelo link enviado por e-mail.';
            $this->registrar($conta, (int) $conta->id, 'redefinir_senha', $descricao);
            $this->banco->transCommit();
        } catch (Throwable $erro) {
            $this->banco->transRollback();
            log_message('error', 'Falha ao redefinir a senha da conta {id}: {mensagem}', [
                'id'       => $conta->id,
                'mensagem' => $erro->getMessage(),
            ]);

            $mensagem = 'Não foi possível salvar a senha. Tente de novo.';

            return $this->resultado(false, 'inesperado', 'ERRO_INESPERADO', $mensagem);
        }

        return $this->resultado(true, 'sucesso', 'SENHA_REDEFINIDA', 'Senha salva. Entre com a nova senha.');
    }

    private function podeRecuperar(User $conta): bool
    {
        return (bool) $conta->active && ! $conta->isBanned();
    }

    private function hashDoToken(string $token): string
    {
        return hash('sha256', $token);
    }

    private function registrar(User $conta, ?int $autor, string $acao, string $descricao): void
    {
        $this->auditoria->registrar([
            'modulo'        => self::MODULO,
            'usuario_id'    => $autor,
            'acao'          => $acao,
            'entidade_tipo' => 'conta',
            'entidade_id'   => (int) $conta->id,
            'descricao'     => $descricao,
            'resultado'     => 'concluida',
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

<?php

declare(strict_types=1);

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Shield\Authentication\Passwords;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use Throwable;

/**
 * Regras das contas de usuário (Shield). Cada alteração entra na auditoria, na mesma transação.
 * A descrição da auditoria nunca traz senha, e-mail ou outro dado pessoal.
 */
final class ContaService
{
    private const MODULO = 'contas';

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

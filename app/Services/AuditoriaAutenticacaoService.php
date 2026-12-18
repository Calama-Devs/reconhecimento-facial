<?php

declare(strict_types=1);

namespace App\Services;

use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;

/**
 * Registra na auditoria os eventos de autenticação do Shield (login, falha de login e logout).
 * Ligado em Config\Events. A descrição nunca traz e-mail, senha ou outro dado pessoal.
 */
final class AuditoriaAutenticacaoService
{
    private const MODULO = 'autenticacao';

    public function __construct(private readonly AuditoriaService $auditoria)
    {
    }

    public function registrarLogin(User $usuario): void
    {
        $this->registrar((int) $usuario->id, 'entrar', 'Login realizado.', 'concluida', (int) $usuario->id);
    }

    /**
     * @param array<string, mixed> $credenciais As credenciais tentadas; só o e-mail é usado,
     *                                          para achar a conta alvo, e não é gravado.
     */
    public function registrarFalhaLogin(array $credenciais): void
    {
        $this->registrar(null, 'entrar', 'Tentativa de login recusada.', 'recusada', $this->contaAlvo($credenciais));
    }

    public function registrarFalhaSegundoFator(User $usuario): void
    {
        $this->registrar(null, 'segundo_fator', 'Código de acesso incorreto.', 'recusada', (int) $usuario->id);
    }

    public function registrarLogout(User $usuario): void
    {
        $this->registrar((int) $usuario->id, 'sair', 'Logout realizado.', 'concluida', (int) $usuario->id);
    }

    private function registrar(?int $usuarioId, string $acao, string $descricao, string $resultado, ?int $contaId): void
    {
        $this->auditoria->registrar([
            'modulo'        => self::MODULO,
            'usuario_id'    => $usuarioId,
            'acao'          => $acao,
            'entidade_tipo' => 'conta',
            'entidade_id'   => $contaId,
            'descricao'     => $descricao,
            'resultado'     => $resultado,
        ]);
    }

    /**
     * @param array<string, mixed> $credenciais
     */
    private function contaAlvo(array $credenciais): ?int
    {
        $email = $credenciais['email'] ?? null;

        if (! is_string($email) || $email === '') {
            return null;
        }

        $conta = model(UserModel::class)->findByCredentials(['email' => $email]);

        return $conta === null ? null : (int) $conta->id;
    }
}

<?php

declare(strict_types=1);

namespace App\Controllers;

use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\Shield\Entities\User;
use LogicException;

/**
 * Troca da própria senha. Obrigatória quando a senha foi definida por outra pessoa
 * (senha temporária): o filtro force-reset traz a conta para cá até a troca.
 */
final class SenhaController extends BaseController
{
    public function index(): string
    {
        return view('senha/index', [
            'trocaObrigatoria' => $this->contaLogada()->requiresPasswordReset(),
        ]);
    }

    public function atualizar(): RedirectResponse
    {
        if (! $this->validate('trocaSenha')) {
            // Sem withInput(): senha nunca volta para o formulário nem fica na sessão.
            return redirect()->route('senha.index')->with('errors', $this->validator->getErrors());
        }

        $resultado = service('contas')->trocarPropriaSenha(
            $this->contaLogada(),
            (string) $this->request->getPost('senha_atual'),
            (string) $this->request->getPost('nova_senha'),
        );

        if (! $resultado['sucesso']) {
            return redirect()->route('senha.index')->with('error', $resultado['mensagem']);
        }

        session()->regenerate(true);

        return redirect()->route('painel')->with('success', $resultado['mensagem']);
    }

    private function contaLogada(): User
    {
        $conta = auth()->user();

        if ($conta === null) {
            throw new LogicException('Rota de senha sem login.');
        }

        return $conta;
    }
}

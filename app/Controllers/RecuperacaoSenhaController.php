<?php

declare(strict_types=1);

namespace App\Controllers;

use CodeIgniter\HTTP\RedirectResponse;

/**
 * Recuperação de senha sem login: pedido do link e criação da nova senha pelo link.
 */
final class RecuperacaoSenhaController extends BaseController
{
    public function solicitar(): string
    {
        return view('recuperacao_senha/solicitar');
    }

    public function enviar(): RedirectResponse|string
    {
        $dados = ['email' => mb_strtolower(trim((string) $this->request->getPost('email')))];

        if (! $this->validateData($dados, 'solicitacaoRecuperacao')) {
            return redirect()->route('senha.recuperar')->withInput()->with('errors', $this->validator->getErrors());
        }

        service('recuperacaoSenha')->solicitar($dados['email']);

        // Mesma resposta exista a conta ou não.
        return view('recuperacao_senha/enviado');
    }

    public function redefinir(string $token): string
    {
        $this->naoGuardarEmCache();

        if (service('recuperacaoSenha')->contaDoToken($token) === null) {
            return view('recuperacao_senha/link_invalido');
        }

        return view('recuperacao_senha/redefinir', ['token' => $token]);
    }

    public function salvar(string $token): RedirectResponse|string
    {
        if (! $this->validate('redefinicaoSenha')) {
            // Sem withInput(): senha nunca volta para o formulário nem fica na sessão.
            return redirect()->route('senha.redefinir', [$token])->with('errors', $this->validator->getErrors());
        }

        $resultado = service('recuperacaoSenha')->redefinir($token, (string) $this->request->getPost('nova_senha'));

        if ($resultado['codigo'] === 'LINK_INVALIDO') {
            return view('recuperacao_senha/link_invalido');
        }

        if (! $resultado['sucesso']) {
            return redirect()->route('senha.redefinir', [$token])->with('error', $resultado['mensagem']);
        }

        return redirect()->route('login')->with('message', $resultado['mensagem']);
    }

    /**
     * A página com o token não fica no cache do navegador nem de intermediários.
     */
    private function naoGuardarEmCache(): void
    {
        $this->response->setHeader('Cache-Control', 'no-store');
    }
}

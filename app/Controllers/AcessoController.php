<?php

declare(strict_types=1);

namespace App\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\Shield\Entities\User;
use LogicException;

/**
 * Acessos de outra conta: grupos, desativação, reativação e nova senha temporária.
 * Rota com permission:acessos.administrar; o AcessoService confere de novo e aplica as proteções.
 */
final class AcessoController extends BaseController
{
    public function editar(int $contaId): string
    {
        $conta = service('contas')->buscarResumo($contaId);

        if ($conta === null) {
            throw PageNotFoundException::forPageNotFound('Conta não encontrada.');
        }

        return view('acesso/editar', [
            'conta'          => $conta,
            'gruposDaConta'  => service('contas')->gruposDaConta($contaId),
            'grupos'         => config('AuthGroups')->groups,
            'ehPropriaConta' => $contaId === (int) $this->contaLogada()->id,
        ]);
    }

    public function alterarGrupos(int $contaId): RedirectResponse
    {
        $grupos = array_values(array_filter((array) $this->request->getPost('grupos'), 'is_string'));

        return $this->voltar($contaId, service('acessos')->alterarGrupos($this->contaLogada(), $contaId, $grupos));
    }

    public function desativar(int $contaId): RedirectResponse
    {
        return $this->voltar($contaId, service('acessos')->desativar($this->contaLogada(), $contaId));
    }

    public function reativar(int $contaId): RedirectResponse
    {
        return $this->voltar($contaId, service('acessos')->reativar($this->contaLogada(), $contaId));
    }

    /**
     * Como na criação: a senha temporária vai direto na resposta, sem sessão e sem cache.
     */
    public function gerarNovaSenha(int $contaId): RedirectResponse|string
    {
        $resultado = service('acessos')->gerarNovaSenha($this->contaLogada(), $contaId);
        $conta     = service('contas')->buscarResumo($contaId);

        if (! $resultado['sucesso'] || $conta === null) {
            return $this->voltar($contaId, $resultado);
        }

        $this->response->setHeader('Cache-Control', 'no-store');

        return view('conta/senha_temporaria', [
            'titulo'          => 'Nova senha temporária',
            'frase'           => 'Nova senha gerada para a conta',
            'username'        => $conta['username'],
            'senhaTemporaria' => $resultado['senhaTemporaria'] ?? '',
        ]);
    }

    /**
     * @param array{sucesso: bool, mensagem: string} $resultado
     */
    private function voltar(int $contaId, array $resultado): RedirectResponse
    {
        return redirect()->route('acessos.editar', [$contaId])
            ->with($resultado['sucesso'] ? 'success' : 'error', $resultado['mensagem']);
    }

    private function contaLogada(): User
    {
        $conta = auth()->user();

        if ($conta === null) {
            throw new LogicException('Rota de acessos sem login.');
        }

        return $conta;
    }
}

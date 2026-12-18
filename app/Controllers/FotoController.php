<?php

declare(strict_types=1);

namespace App\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Shield\Entities\User;
use LogicException;

/**
 * Fotos de rosto de uma pessoa: consulta (faces.consultar) e exclusão (faces.excluir).
 * As permissões são conferidas de novo no Service; cada foto vista é auditada.
 */
final class FotoController extends BaseController
{
    public function index(int $pessoaId): string
    {
        $pessoa = $this->pessoaOu404($pessoaId);
        $conta  = $this->contaLogada();

        return view('foto/index', [
            'pessoa'       => $pessoa,
            'fotos'        => service('fotosFaciais')->listarFotos($pessoaId),
            'podeExcluir'  => $conta->can('faces.excluir'),
            'podeCadastrar' => $conta->can('faces.cadastrar') && $pessoa['situacao'] === 'ativa',
        ]);
    }

    public function imagem(int $pessoaId, int $fotoId): ResponseInterface
    {
        $resultado = service('fotosFaciais')->lerFoto($this->contaLogada(), $pessoaId, $fotoId);

        if (! $resultado['sucesso'] || ! isset($resultado['imagem'])) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $this->response
            ->setHeader('Content-Type', 'image/jpeg')
            ->setHeader('Cache-Control', 'no-store, private')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setBody($resultado['imagem']);
    }

    public function excluir(int $pessoaId, int $fotoId): RedirectResponse
    {
        $this->pessoaOu404($pessoaId);

        $resultado = service('fotosFaciais')->excluirFotos($this->contaLogada(), $pessoaId, $fotoId);

        return $this->voltar($pessoaId, $resultado);
    }

    public function excluirTodas(int $pessoaId): RedirectResponse
    {
        $this->pessoaOu404($pessoaId);

        return $this->voltar($pessoaId, service('fotosFaciais')->excluirFotos($this->contaLogada(), $pessoaId));
    }

    /**
     * @param array{sucesso: bool, mensagem: string} $resultado
     */
    private function voltar(int $pessoaId, array $resultado): RedirectResponse
    {
        return redirect()->route('fotos.index', [$pessoaId])
            ->with($resultado['sucesso'] ? 'success' : 'error', $resultado['mensagem']);
    }

    /**
     * @return array<string, mixed>
     */
    private function pessoaOu404(int $pessoaId): array
    {
        return service('pessoas')->buscarPessoa($pessoaId) ?? throw PageNotFoundException::forPageNotFound();
    }

    private function contaLogada(): User
    {
        return auth()->user() ?? throw new LogicException('Rota de fotos sem login.');
    }
}

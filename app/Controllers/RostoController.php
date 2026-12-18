<?php

declare(strict_types=1);

namespace App\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Shield\Entities\User;
use LogicException;

/**
 * Cadastro de rosto pela câmera do navegador (permissão faces.cadastrar, conferida de novo no Service).
 *
 * A página captura as fotos com o detector do próprio navegador; o servidor avalia cada uma
 * (sem gravar) e, na confirmação, refaz a avaliação e grava as fotos.
 */
final class RostoController extends BaseController
{
    use RespostaJson;

    public function cadastrar(int $pessoaId): string
    {
        $pessoa = $this->pessoaOu404($pessoaId);

        // O detector do navegador é WebAssembly; esta é a única liberação na CSP, e só nesta página.
        $this->response->getCSP()->addScriptSrc('wasm-unsafe-eval');

        return view('rosto/cadastrar', [
            'pessoa'      => $pessoa,
            'fotosAtuais' => service('rostos')->contarFotos($pessoaId),
            'regras'      => config('CadastroRosto'),
        ]);
    }

    public function avaliar(int $pessoaId): ResponseInterface
    {
        $this->pessoaOu404($pessoaId);
        $conteudo = $this->lerArquivo($this->request->getFile('foto'));

        $resultado = $conteudo === null
            ? $this->recusa('FOTO_AUSENTE', 'Nenhuma imagem foi enviada.')
            : service('rostos')->avaliar($conteudo);

        return $this->responderJson($resultado);
    }

    public function salvar(int $pessoaId): ResponseInterface
    {
        $this->pessoaOu404($pessoaId);

        $conteudos = array_map($this->lerArquivo(...), $this->request->getFileMultiple('fotos') ?? []);

        if (in_array(null, $conteudos, true)) {
            return $this->responderJson($this->recusa('FOTOS_INCOMPLETAS', 'Uma das fotos não chegou. Tente de novo.'));
        }

        $origem    = $this->request->getUserAgent()->isMobile() ? 'celular' : 'webcam';
        $resultado = service('rostos')->cadastrar($this->contaLogada(), $pessoaId, array_values($conteudos), $origem);

        if ($resultado['sucesso']) {
            session()->setFlashdata('success', $resultado['mensagem']);
            $resultado['redirecionar'] = url_to('pessoas.index');
        }

        return $this->responderJson($resultado);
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
        return auth()->user() ?? throw new LogicException('Rota de rosto sem login.');
    }
}

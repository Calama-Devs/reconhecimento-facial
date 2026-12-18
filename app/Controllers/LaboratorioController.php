<?php

declare(strict_types=1);

namespace App\Controllers;

use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Shield\Entities\User;
use LogicException;

/**
 * Laboratório facial (permissão laboratorio.usar, conferida de novo no Service).
 *
 * "Quem sou eu?": identifica quem está na frente da câmera, mostra as pessoas mais parecidas, a
 * decisão e os tempos. Limiar e margem podem ser ajustados na tela, só para teste e calibração.
 */
final class LaboratorioController extends BaseController
{
    use RespostaJson;

    public function quemSouEu(): string
    {
        // O detector do navegador é WebAssembly; esta é a única liberação na CSP, e só nesta página.
        $this->response->getCSP()->addScriptSrc('wasm-unsafe-eval');

        return view('laboratorio/quem_sou_eu', [
            'regra' => config('Reconhecimento'),
        ]);
    }

    public function identificar(): ResponseInterface
    {
        if (! $this->validate('identificacaoLaboratorio')) {
            $erros = $this->validator->getErrors();

            return $this->responderJson($this->recusa('DADOS_INVALIDOS', (string) reset($erros)));
        }

        $conteudo = $this->lerArquivo($this->request->getFile('foto'));

        if ($conteudo === null) {
            return $this->responderJson($this->recusa('FOTO_AUSENTE', 'Nenhuma imagem foi enviada.'));
        }

        return $this->responderJson(service('identificacao')->identificarNoLaboratorio(
            $this->contaLogada(),
            $conteudo,
            $this->numeroOuNulo('limiar'),
            $this->numeroOuNulo('margem'),
            $this->numeroOuNulo('tempo_navegador'),
        ));
    }

    private function numeroOuNulo(string $campo): ?float
    {
        $valor = $this->request->getPost($campo);

        return is_string($valor) && $valor !== '' ? (float) $valor : null;
    }

    private function contaLogada(): User
    {
        return auth()->user() ?? throw new LogicException('Rota do laboratório sem login.');
    }
}

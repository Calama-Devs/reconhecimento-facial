<?php

namespace App\Controllers;

use CodeIgniter\Controller;
use CodeIgniter\HTTP\CLIRequest;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

/**
 * Base de todos os controllers do sistema.
 *
 * Deixa prontos, para o layout principal, os itens do menu e o nome da conta logada.
 * Métodos novos aqui devem ser protected ou private.
 */
abstract class BaseController extends Controller
{
    /**
     * @param CLIRequest|IncomingRequest $request
     *
     * @return void
     */
    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        // Não editar: precisa rodar antes do resto.
        parent::initController($request, $response, $logger);

        $renderizador = service('renderer');
        $renderizador->setVar('itensMenu', service('menu')->itensVisiveis());
        $renderizador->setVar('nomeConta', $this->nomeDaContaLogada());
    }

    private function nomeDaContaLogada(): ?string
    {
        $usuario = auth()->user();

        if ($usuario === null) {
            return null;
        }

        return $usuario->username ?? $usuario->email;
    }
}

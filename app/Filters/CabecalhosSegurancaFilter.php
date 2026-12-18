<?php

declare(strict_types=1);

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Cabeçalhos de segurança que o filtro secureheaders do CodeIgniter não envia.
 *
 * - Permissions-Policy: a câmera só pode ser usada pelo próprio sistema; microfone,
 *   localização e pagamentos ficam desligados.
 * - Cross-Origin-Opener-Policy: isola a janela de páginas de outros sites.
 * - Strict-Transport-Security (HSTS): só em produção e em HTTPS. Sem includeSubDomains,
 *   para não afetar outros subdomínios de ifrocalama.com.
 */
final class CabecalhosSegurancaFilter implements FilterInterface
{
    private const HSTS_SEGUNDOS = 31_536_000;

    public function before(RequestInterface $request, $arguments = null)
    {
        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null): ResponseInterface
    {
        $response->setHeader('Permissions-Policy', 'camera=(self), microphone=(), geolocation=(), payment=(), usb=()');
        $response->setHeader('Cross-Origin-Opener-Policy', 'same-origin');

        if (ENVIRONMENT === 'production' && $request instanceof IncomingRequest && $request->isSecure()) {
            $response->setHeader('Strict-Transport-Security', 'max-age=' . self::HSTS_SEGUNDOS);
        }

        return $response;
    }
}

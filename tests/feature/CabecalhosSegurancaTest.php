<?php

declare(strict_types=1);

namespace Tests\Feature;

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Toda resposta sai com os cabeçalhos de segurança e uma CSP sem 'unsafe-inline'.
 *
 * @internal
 */
final class CabecalhosSegurancaTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrateOnce = true;
    protected $namespace   = null;

    public function testRespostaTrazCabecalhosDeSeguranca(): void
    {
        $resposta = $this->get('login');

        $resposta->assertHeader('X-Content-Type-Options', 'nosniff');
        $resposta->assertHeader('Referrer-Policy', 'same-origin');
        $resposta->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');
        $resposta->assertHeader(
            'Permissions-Policy',
            'camera=(self), microphone=(), geolocation=(), payment=(), usb=()'
        );
    }

    public function testCspNaoLiberaCodigoInlineNemOutrasOrigens(): void
    {
        // A CSP é montada no envio da resposta; o teste monta do mesmo jeito.
        $resposta = $this->get('login')->response();
        $resposta->getCSP()->finalize($resposta);
        $csp = $resposta->getHeaderLine('Content-Security-Policy');

        $this->assertNotSame('', $csp);
        $this->assertStringNotContainsString('unsafe-inline', $csp);
        $this->assertStringNotContainsString('unsafe-eval', $csp);
        $this->assertStringNotContainsString('*', $csp);
        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString("script-src-attr 'none'", $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
    }

    public function testHstsSoEmProducao(): void
    {
        $resposta = $this->get('login');

        $this->assertFalse($resposta->response()->hasHeader('Strict-Transport-Security'));
    }
}

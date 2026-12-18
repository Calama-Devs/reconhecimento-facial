<?php

declare(strict_types=1);

namespace Tests\Unit;

use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\SiteURI;
use CodeIgniter\HTTP\UserAgent;
use CodeIgniter\Test\CIUnitTestCase;
use Config\App;

/**
 * O IP do visitante vem do CF-Connecting-IP só quando a requisição chega do Cloudflare.
 * Base do limite de tentativas de login e do IP gravado na auditoria.
 *
 * @internal
 */
final class IpRealCloudflareTest extends CIUnitTestCase
{
    protected function tearDown(): void
    {
        service('superglobals')->unsetServer('REMOTE_ADDR')->unsetServer('HTTP_CF_CONNECTING_IP');

        parent::tearDown();
    }

    public function testUsaCfConnectingIpQuandoVemDoCloudflare(): void
    {
        $requisicao = $this->requisicaoDe('172.71.238.19', '200.129.10.20');

        $this->assertSame('200.129.10.20', $requisicao->getIPAddress());
    }

    public function testIgnoraCfConnectingIpQuandoNaoVemDoCloudflare(): void
    {
        $requisicao = $this->requisicaoDe('45.190.141.170', '200.129.10.20');

        $this->assertSame('45.190.141.170', $requisicao->getIPAddress());
    }

    private function requisicaoDe(string $remoteAddr, string $cfConnectingIp): IncomingRequest
    {
        service('superglobals')
            ->setServer('REMOTE_ADDR', $remoteAddr)
            ->setServer('HTTP_CF_CONNECTING_IP', $cfConnectingIp);

        $configuracao = config(App::class);

        return new IncomingRequest(
            $configuracao,
            new SiteURI($configuracao),
            null,
            new UserAgent()
        );
    }
}

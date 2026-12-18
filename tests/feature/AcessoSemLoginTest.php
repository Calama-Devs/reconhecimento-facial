<?php

declare(strict_types=1);

namespace Tests\Feature;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Security\Exceptions\SecurityException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Sem login, nenhuma página interna abre, e as rotas de autenticação
 * só existem do jeito seguro.
 *
 * @internal
 */
final class AcessoSemLoginTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrateOnce = true;
    protected $namespace   = null;

    public function testPaginaInicialRedirecionaParaLoginSemSessao(): void
    {
        $resposta = $this->get('/');

        $resposta->assertRedirectTo(site_url('login'));
    }

    public function testPaginaDeLoginAbreSemSessao(): void
    {
        $resposta = $this->get('login');

        $resposta->assertOK();
        $this->assertStringContainsString('name="password"', (string) $resposta->getBody());
    }

    public function testTelaDeLoginUsaLayoutProprioSemCodigoInline(): void
    {
        $html = (string) $this->get('login')->getBody();

        $this->assertStringContainsString('Sistema de Acesso', $html);
        $this->assertStringContainsString('assets/js/autenticacao/login.js?v=', $html);
        $this->assertStringNotContainsString('name="remember"', $html);
        $this->assertStringNotContainsString('cdn.', $html);
        $this->assertDoesNotMatchRegularExpression('/\sstyle="|\son[a-z]+="|<script>/i', $html);
    }

    public function testRotaDeCadastroAbertoNaoExiste(): void
    {
        $this->expectException(PageNotFoundException::class);

        $this->get('register');
    }

    public function testRotaDeLinkMagicoNaoExiste(): void
    {
        $this->expectException(PageNotFoundException::class);

        $this->get('login/magic-link');
    }

    public function testLogoutPorGetNaoExiste(): void
    {
        $this->expectException(PageNotFoundException::class);

        $this->get('logout');
    }

    public function testLoginSemTokenCsrfERecusado(): void
    {
        $this->expectException(SecurityException::class);

        $this->post('login', ['email' => 'teste@example.com', 'password' => 'qualquer-coisa']);
    }
}

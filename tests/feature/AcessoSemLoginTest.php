<?php

declare(strict_types=1);

namespace Tests\Feature;

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Sem login, nenhuma página interna pode ser aberta.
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

    public function testCadastroAbertoEstaDesligado(): void
    {
        $resposta = $this->get('register');

        $resposta->assertRedirect();
        $this->assertStringNotContainsString('name="password_confirm"', (string) $resposta->getBody());
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature;

use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Painel inicial no layout principal, com menu e saída por POST.
 *
 * @internal
 */
final class PainelTest extends CIUnitTestCase
{
    use AuthenticationTesting;
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrateOnce = true;
    protected $namespace   = null;

    public function testContaLogadaVePainelComMenuENome(): void
    {
        $resposta = $this->actingAs($this->conta())->get('/');

        $resposta->assertOK();
        $resposta->assertSee('Painel');
        $resposta->assertSee('maria.painel');
        $resposta->assertSeeElement('#sidebar .menu-items.active');
    }

    public function testSairEUmFormularioPostComTokenCsrf(): void
    {
        $html = (string) $this->actingAs($this->conta())->get('/')->getBody();

        $this->assertMatchesRegularExpression(
            '#<form action="[^"]*logout" method="post">\s*<input type="hidden" name="csrf_test_name"#',
            $html
        );
    }

    public function testPainelNaoTemCodigoInlineNemCdn(): void
    {
        $html = (string) $this->actingAs($this->conta())->get('/')->getBody();

        $this->assertStringNotContainsString('cdn.', $html);
        $this->assertDoesNotMatchRegularExpression('/\sstyle="|\son[a-z]+="|<script>/i', $html);
    }

    private function conta(): User
    {
        $usuarios = model(UserModel::class);
        $usuario  = $usuarios->where('username', 'maria.painel')->first();

        if ($usuario === null) {
            $usuarios->save(new User(['username' => 'maria.painel', 'email' => 'maria.painel@example.com']));
            $usuario = $usuarios->findById($usuarios->getInsertID());
            $usuario->syncGroups('usuario');
        }

        return $usuario;
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature;

use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Services;

/**
 * Rotas do laboratório "Quem sou eu?" (laboratorio.usar).
 *
 * @internal
 */
final class LaboratorioTest extends CIUnitTestCase
{
    use AuthenticationTesting;
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $refresh   = true;
    protected $namespace = null;

    protected function setUp(): void
    {
        parent::setUp();

        Services::resetSingle('auth');
        Services::resetSingle('csp');
        Services::resetSingle('response');
    }

    public function testPaginaAbreComARegraPadraoEADeteccaoLiberada(): void
    {
        $pagina = $this->actingAs($this->conta('administrador'))->get('quem-sou-eu');

        $pagina->assertOK();
        $pagina->assertSee('Quem sou eu?');
        $this->assertStringContainsString('id="lab-limiar" name="limiar"', (string) $pagina->getBody());
        $this->assertStringContainsString('value="0.363"', (string) $pagina->getBody());
        $pagina->assertSee('js/laboratorio/quem_sou_eu.js');
        $this->assertMatchesRegularExpression(
            "/script-src 'self'[^;]* 'wasm-unsafe-eval';/",
            $this->politica($pagina->response()),
        );
    }

    public function testMenuMostraOLaboratorioSoParaQuemPodeUsar(): void
    {
        $this->actingAs($this->conta('administrador'))->get('/')->assertSee('Quem sou eu?');

        Services::resetSingle('auth');

        $this->actingAs($this->conta('sistema'))->get('/')->assertDontSee('Quem sou eu?');
    }

    public function testSemPermissaoNaoEntraNemIdentifica(): void
    {
        $sistema = $this->conta('sistema');

        $this->actingAs($sistema)->get('quem-sou-eu')->assertRedirect();
        $this->actingAs($sistema)->post('quem-sou-eu/identificar', $this->csrf())->assertRedirect();
    }

    public function testTodoGrupoComTelaUsaOLaboratorio(): void
    {
        foreach (['recepcao', 'cadastrador', 'usuario'] as $grupo) {
            Services::resetSingle('auth');

            $this->actingAs($this->conta($grupo))->get('quem-sou-eu')->assertOK();
        }
    }

    public function testIdentificarSemImagemRespondeJson(): void
    {
        $resposta = $this->actingAs($this->conta('administrador'))->post('quem-sou-eu/identificar', $this->csrf());

        $resposta->assertStatus(422);
        $resposta->assertJSONFragment(['sucesso' => false, 'codigo' => 'FOTO_AUSENTE']);
        $this->assertNotSame('', $resposta->response()->getHeaderLine('X-CSRF-TOKEN'));
    }

    public function testRecusaLimiarForaDaFaixa(): void
    {
        $resposta = $this->actingAs($this->conta('administrador'))
            ->post('quem-sou-eu/identificar', ['limiar' => '1.5'] + $this->csrf());

        $resposta->assertStatus(422);
        $resposta->assertJSONFragment([
            'codigo'   => 'DADOS_INVALIDOS',
            'mensagem' => 'O limiar deve ser um número entre 0 e 1.',
        ]);
        $this->dontSeeInDatabase('identificacoes', ['id >' => 0]);
    }

    private function politica(ResponseInterface $resposta): string
    {
        $resposta->getCSP()->finalize($resposta);

        return $resposta->getHeaderLine('Content-Security-Policy');
    }

    /**
     * @return array<string, string>
     */
    private function csrf(): array
    {
        return [csrf_token() => csrf_hash()];
    }

    private function conta(string $grupo): User
    {
        $usuarios = model(UserModel::class, false);
        $usuarios->save(new User([
            'username' => 'membro_' . $grupo,
            'email'    => 'membro_' . $grupo . '@example.com',
            'password' => 'Senha-de-teste-bem-longa-42',
            'active'   => true,
        ]));
        $conta = $usuarios->findById($usuarios->getInsertID());
        $conta->addGroup($grupo);

        return $conta;
    }
}

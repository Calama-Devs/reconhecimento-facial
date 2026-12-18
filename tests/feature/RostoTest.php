<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\PessoaModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Services;

/**
 * Rotas do cadastro de rosto (faces.cadastrar).
 *
 * @internal
 */
final class RostoTest extends CIUnitTestCase
{
    use AuthenticationTesting;
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $refresh   = true;
    protected $namespace = null;

    private int $pessoaId;

    protected function setUp(): void
    {
        parent::setUp();

        Services::resetSingle('auth');
        Services::resetSingle('pager');

        $this->pessoaId = (int) model(PessoaModel::class, false)->insert([
            'tipo'      => 'aluno',
            'nome'      => 'Lia Moraes',
            'matricula' => '2024LM01',
            'situacao'  => 'ativa',
        ]);
    }

    public function testPaginaAbreComADeteccaoLiberadaSoNela(): void
    {
        $cadastrador = $this->conta('cadastro', 'cadastrador');

        $pagina = $this->actingAs($cadastrador)->get("pessoas/{$this->pessoaId}/rosto");
        $pagina->assertOK();
        $pagina->assertSee('Lia Moraes');
        $pagina->assertSee('vendor/mediapipe/vision_bundle.js');
        $this->assertMatchesRegularExpression(
            "/script-src 'self'[^;]* 'wasm-unsafe-eval';/",
            $this->politica($pagina->response()),
        );

        // Em produção cada requisição começa do zero; aqui a resposta é compartilhada.
        Services::resetSingle('csp');
        Services::resetSingle('response');

        $lista = $this->actingAs($cadastrador)->get('pessoas');
        $lista->assertSee("pessoas/{$this->pessoaId}/rosto");
        $this->assertStringNotContainsString('wasm-unsafe-eval', $this->politica($lista->response()));
    }

    private function politica(ResponseInterface $resposta): string
    {
        $resposta->getCSP()->finalize($resposta);

        return $resposta->getHeaderLine('Content-Security-Policy');
    }

    public function testSemPermissaoNaoEntraNemEnvia(): void
    {
        $usuario = $this->conta('comum', 'usuario');

        $this->actingAs($usuario)->get("pessoas/{$this->pessoaId}/rosto")->assertRedirect();
        $this->actingAs($usuario)->post("pessoas/{$this->pessoaId}/rosto/avaliar", $this->csrf())->assertRedirect();
        $this->actingAs($usuario)->post("pessoas/{$this->pessoaId}/rosto", $this->csrf())->assertRedirect();
    }

    public function testAvaliarSemImagemRespondeJsonComOTokenNovo(): void
    {
        $resposta = $this->actingAs($this->conta('cadastro', 'cadastrador'))
            ->post("pessoas/{$this->pessoaId}/rosto/avaliar", $this->csrf());

        $resposta->assertStatus(422);
        $resposta->assertJSONFragment(['sucesso' => false, 'codigo' => 'FOTO_AUSENTE']);
        $this->assertNotSame('', $resposta->response()->getHeaderLine('X-CSRF-TOKEN'));
        $this->assertStringContainsString('no-store', $resposta->response()->getHeaderLine('Cache-Control'));
    }

    public function testSalvarSemFotosNaoGravaNada(): void
    {
        $resposta = $this->actingAs($this->conta('cadastro', 'cadastrador'))
            ->post("pessoas/{$this->pessoaId}/rosto", $this->csrf());

        $resposta->assertStatus(422);
        $resposta->assertJSONFragment(['codigo' => 'FOTOS_INCOMPLETAS']);
        $this->dontSeeInDatabase('fotos_faciais', ['pessoa_id' => $this->pessoaId]);
    }

    public function testPessoaInativaNaoAbreACamera(): void
    {
        model(PessoaModel::class, false)->update($this->pessoaId, ['situacao' => 'inativa']);

        $pagina = $this->actingAs($this->conta('cadastro', 'cadastrador'))->get("pessoas/{$this->pessoaId}/rosto");

        $pagina->assertSee('Esta pessoa está inativa.');
        $this->assertStringNotContainsString('id="cadastro-rosto"', (string) $pagina->getBody());
        $pagina->assertDontSee('vision_bundle.js');
    }

    public function testPessoaInexistenteDa404(): void
    {
        $this->expectException(PageNotFoundException::class);

        $this->actingAs($this->conta('cadastro', 'cadastrador'))->get('pessoas/999/rosto');
    }

    /**
     * @return array<string, string>
     */
    private function csrf(): array
    {
        return [csrf_token() => csrf_hash()];
    }

    private function conta(string $nome, string $grupo): User
    {
        $usuarios = model(UserModel::class, false);
        $usuarios->save(new User([
            'username' => $nome,
            'email'    => $nome . '@example.com',
            'password' => 'Senha-de-teste-bem-longa-42',
            'active'   => true,
        ]));
        $conta = $usuarios->findById($usuarios->getInsertID());
        $conta->addGroup($grupo);

        return $conta;
    }
}

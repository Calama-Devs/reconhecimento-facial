<?php

declare(strict_types=1);

namespace Tests\Feature;

use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Services;

/**
 * Criação de conta: só com contas.criar; nasce no grupo padrão, ativa e com senha temporária.
 *
 * @internal
 */
final class ContasCriarTest extends CIUnitTestCase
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
    }

    public function testContaSemPermissaoNaoCria(): void
    {
        $recepcao = $this->conta('recepcionista', 'recepcao');

        $this->actingAs($recepcao)->get('contas/nova')->assertRedirect();
        $this->actingAs($recepcao)
            ->post('contas', $this->formulario('nova.pessoa', 'nova@example.com'))
            ->assertRedirect();

        $this->dontSeeInDatabase('users', ['username' => 'nova.pessoa']);
    }

    public function testAdministradorCriaContaComSenhaTemporaria(): void
    {
        $administrador = $this->conta('chefe', 'administrador');

        $resposta = $this->actingAs($administrador)
            ->post('contas', $this->formulario(' Maria.Silva ', 'Maria.Silva@Example.com'));

        $resposta->assertOK();
        $resposta->assertSee('Conta criada:');
        $this->assertStringContainsString('no-store', $resposta->response()->getHeaderLine('Cache-Control'));

        $conta = model(UserModel::class, false)->findByCredentials(['email' => 'maria.silva@example.com']);
        $this->assertInstanceOf(User::class, $conta);
        $this->assertSame('maria.silva', $conta->username);
        $this->assertTrue((bool) $conta->active);
        $this->assertSame(['usuario'], $conta->getGroups());
        $this->assertTrue($conta->requiresPasswordReset());

        $this->assertMatchesRegularExpression(
            '#id="senha-temporaria"\s+value="([A-Za-z0-9]{5}(?:-[A-Za-z0-9]{5}){3})"#',
            (string) $resposta->getBody(),
        );
        preg_match('#id="senha-temporaria"\s+value="([^"]+)"#', (string) $resposta->getBody(), $achado);
        $this->assertTrue(service('passwords')->verify($achado[1], (string) $conta->password_hash));

        $this->seeInDatabase('eventos_auditoria', [
            'modulo'      => 'contas',
            'acao'        => 'criar',
            'resultado'   => 'concluida',
            'usuario_id'  => $administrador->id,
            'entidade_id' => $conta->id,
        ]);
    }

    public function testEmailRepetidoERecusado(): void
    {
        $administrador = $this->conta('chefe', 'administrador');

        $resposta = $this->actingAs($administrador)
            ->post('contas', $this->formulario('outro.nome', 'CHEFE@example.com'));

        $resposta->assertRedirectTo(url_to('contas.nova'));
        $this->assertSame('Já existe uma conta com esse e-mail.', ((array) session('errors'))['email'] ?? null);
        $this->dontSeeInDatabase('users', ['username' => 'outro.nome']);
    }

    public function testNomeDeUsuarioInvalidoERecusado(): void
    {
        $administrador = $this->conta('chefe', 'administrador');

        $this->actingAs($administrador)->post('contas', $this->formulario('joão silva', 'joao@example.com'));

        $this->assertArrayHasKey('username', (array) session('errors'));
        $this->dontSeeInDatabase('eventos_auditoria', ['acao' => 'criar']);
    }

    public function testListaMostraBotaoNovaContaParaQuemPodeCriar(): void
    {
        $this->actingAs($this->conta('chefe', 'administrador'))->get('contas')->assertSee('Nova conta');
    }

    /**
     * @return array<string, string>
     */
    private function formulario(string $username, string $email): array
    {
        return [csrf_token() => csrf_hash(), 'username' => $username, 'email' => $email];
    }

    private function conta(string $nome, string $grupo): User
    {
        $usuarios = model(UserModel::class, false);
        $usuarios->save(new User(['username' => $nome, 'email' => $nome . '@example.com', 'active' => true]));

        $conta = $usuarios->findById($usuarios->getInsertID());
        $conta->syncGroups($grupo);

        return $conta;
    }
}

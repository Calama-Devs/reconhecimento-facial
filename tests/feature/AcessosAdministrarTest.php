<?php

declare(strict_types=1);

namespace Tests\Feature;

use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use Config\Services;

/**
 * Administração de acessos de outra conta: só com acessos.administrar (superadmin).
 *
 * @internal
 */
final class AcessosAdministrarTest extends CIUnitTestCase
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

    public function testAdministradorNaoAdministraAcessos(): void
    {
        $administrador = $this->conta('chefe', 'administrador');
        $alvo          = $this->conta('joao', 'usuario');

        $this->actingAs($administrador)->get('contas/' . $alvo->id . '/acessos')->assertRedirect();
        $this->actingAs($administrador)->get('permissoes')->assertRedirect();
        $this->enviar($administrador, $alvo, 'grupos', ['grupos' => ['superadmin']])->assertRedirect();

        $this->assertSame(['usuario'], $this->recarregar($alvo)->getGroups());
        $this->actingAs($administrador)->get('contas')->assertDontSee('Gerenciar');
    }

    public function testSuperadminAlteraGruposDeOutraConta(): void
    {
        $superadmin = $this->conta('raiz', 'superadmin');
        $alvo       = $this->conta('joao', 'usuario');

        $this->actingAs($superadmin)->get('contas')->assertSee('Gerenciar');
        $this->actingAs($superadmin)->get('contas/' . $alvo->id . '/acessos')->assertSee('Salvar grupos');

        $resposta = $this->enviar($superadmin, $alvo, 'grupos', ['grupos' => ['recepcao', 'cadastrador']]);

        $resposta->assertRedirectTo(url_to('acessos.editar', $alvo->id));
        $resposta->assertSessionHas('success', 'Grupos alterados.');
        $grupos = $this->recarregar($alvo)->getGroups();
        sort($grupos);
        $this->assertSame(['cadastrador', 'recepcao'], $grupos);
        $this->seeInDatabase('eventos_auditoria', [
            'acao'        => 'alterar_grupos',
            'usuario_id'  => $superadmin->id,
            'entidade_id' => $alvo->id,
            'descricao'   => 'Grupos da conta alterados para: Cadastrador, Recepção.',
        ]);
    }

    public function testGrupoInexistenteERecusado(): void
    {
        $superadmin = $this->conta('raiz', 'superadmin');
        $alvo       = $this->conta('joao', 'usuario');

        $this->enviar($superadmin, $alvo, 'grupos', ['grupos' => ['dono-do-mundo']])
            ->assertSessionHas('error', 'Escolha ao menos um grupo válido.');

        $this->assertSame(['usuario'], $this->recarregar($alvo)->getGroups());
    }

    public function testNaoAlteraAPropriaConta(): void
    {
        $superadmin = $this->conta('raiz', 'superadmin');

        $this->actingAs($superadmin)->get('contas/' . $superadmin->id . '/acessos')->assertSee('Esta é a sua conta.');
        $this->enviar($superadmin, $superadmin, 'grupos', ['grupos' => ['usuario']])
            ->assertSessionHas('error', 'Você não pode alterar o acesso da sua própria conta.');
        $this->enviar($superadmin, $superadmin, 'desativar');

        $this->assertSame(['superadmin'], $this->recarregar($superadmin)->getGroups());
        $this->assertTrue((bool) $this->recarregar($superadmin)->active);
    }

    public function testDesativarTiraAContaEReativarDevolve(): void
    {
        $superadmin = $this->conta('raiz', 'superadmin');
        $alvo       = $this->conta('joao', 'recepcao');

        $this->enviar($superadmin, $alvo, 'desativar')->assertSessionHas('success', 'Conta desativada.');

        $desativada = $this->recarregar($alvo);
        $this->assertFalse((bool) $desativada->active);
        $this->assertTrue($desativada->isBanned());
        $this->seeInDatabase('eventos_auditoria', ['acao' => 'desativar', 'entidade_id' => $alvo->id]);

        // A sessão aberta da conta desativada cai na próxima página.
        Services::resetSingle('auth');
        $this->actingAs($desativada)->get('/')->assertRedirectTo(url_to('login'));
        Services::resetSingle('auth');

        $this->enviar($superadmin, $alvo, 'reativar')->assertSessionHas('success', 'Conta reativada.');

        $reativada = $this->recarregar($alvo);
        $this->assertTrue((bool) $reativada->active);
        $this->assertFalse($reativada->isBanned());
    }

    public function testGerarNovaSenhaTemporaria(): void
    {
        $superadmin = $this->conta('raiz', 'superadmin');
        $alvo       = $this->conta('joao', 'recepcao');

        $resposta = $this->enviar($superadmin, $alvo, 'nova-senha');

        $resposta->assertOK();
        $resposta->assertSee('Nova senha gerada para a conta');
        $this->assertStringContainsString('no-store', $resposta->response()->getHeaderLine('Cache-Control'));

        preg_match('#id="senha-temporaria"\s+value="([^"]+)"#', (string) $resposta->getBody(), $achado);
        $conta = $this->recarregar($alvo);
        $this->assertTrue(service('passwords')->verify($achado[1] ?? '', (string) $conta->password_hash));
        $this->assertTrue($conta->requiresPasswordReset());
        $this->seeInDatabase('eventos_auditoria', ['acao' => 'gerar_senha', 'entidade_id' => $alvo->id]);
    }

    public function testQuadroDePermissoes(): void
    {
        $resposta = $this->actingAs($this->conta('raiz', 'superadmin'))->get('permissoes');

        $resposta->assertOK();
        $resposta->assertSee('acessos.administrar');
        $resposta->assertSee('Recepção');
    }

    /**
     * @param array<string, mixed> $dados
     */
    private function enviar(User $operador, User $alvo, string $acao, array $dados = []): TestResponse
    {
        return $this->actingAs($operador)
            ->post('contas/' . $alvo->id . '/' . $acao, [csrf_token() => csrf_hash()] + $dados);
    }

    private function recarregar(User $conta): User
    {
        $salva = model(UserModel::class, false)->findById($conta->id);
        $this->assertInstanceOf(User::class, $salva);

        return $salva;
    }

    private function conta(string $nome, string $grupo): User
    {
        $usuarios = model(UserModel::class, false);
        $usuarios->save(new User([
            'username' => $nome,
            'email'    => $nome . '@example.com',
            'password' => 'Senha-de-teste-das-contas-71',
            'active'   => true,
        ]));

        $conta = $usuarios->findById($usuarios->getInsertID());
        $conta->syncGroups($grupo);

        return $conta;
    }
}

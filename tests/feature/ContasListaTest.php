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
 * Lista de contas: só com contas.consultar, com pesquisa e situação.
 *
 * @internal
 */
final class ContasListaTest extends CIUnitTestCase
{
    use AuthenticationTesting;
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $refresh   = true;
    protected $namespace = null;

    protected function setUp(): void
    {
        parent::setUp();

        // Serviços compartilhados guardariam a conta e a URL de um teste anterior.
        Services::resetSingle('auth');
        Services::resetSingle('pager');
    }

    public function testContaSemPermissaoNaoAbreAListaNemVeOMenu(): void
    {
        $conta = $this->conta('maria', 'usuario');

        // Sem permissão, o Shield devolve para a página inicial.
        $negada = $this->actingAs($conta)->get('contas');
        $negada->assertRedirect();
        $this->assertSame(rtrim(site_url('/'), '/'), rtrim((string) $negada->getRedirectUrl(), '/'));
        $this->actingAs($conta)->get('/')->assertDontSee('mdi-account-multiple');
    }

    public function testAdministradorVeContasAtivasComEmailEGrupos(): void
    {
        $this->conta('joao', 'recepcao');
        $this->conta('antiga', 'cadastrador', false);

        $resposta = $this->actingAs($this->conta('chefe', 'administrador'))->get('contas');

        $resposta->assertOK();
        $resposta->assertSee('mdi-account-multiple');
        $resposta->assertSee('joao@example.com');
        $resposta->assertSee('Recepção');
        $resposta->assertDontSee('antiga@example.com');
    }

    public function testFiltraContasInativas(): void
    {
        $this->conta('joao', 'recepcao');
        $this->conta('antiga', 'cadastrador', false);

        $resposta = $this->actingAs($this->conta('chefe', 'administrador'))->get('contas?situacao=inativas');

        $resposta->assertSee('antiga@example.com');
        $resposta->assertDontSee('joao@example.com');
    }

    public function testPesquisaPorParteDoEmailOuDoNome(): void
    {
        $this->conta('joao', 'recepcao');
        $this->conta('carla', 'recepcao');

        $administrador = $this->conta('chefe', 'administrador');

        $porNome = $this->actingAs($administrador)->get('contas?pesquisa=carl');
        $porNome->assertSee('carla@example.com');
        $porNome->assertDontSee('joao@example.com');

        $porEmail = $this->actingAs($administrador)->get('contas?pesquisa=joao%40exa');
        $porEmail->assertSee('joao@example.com');
        $porEmail->assertDontSee('carla@example.com');
    }

    public function testCuringaNaPesquisaETratadoComoTexto(): void
    {
        $this->conta('joao', 'recepcao');

        $resposta = $this->actingAs($this->conta('chefe', 'administrador'))->get('contas?pesquisa=%25');

        $resposta->assertSee('Nenhuma conta encontrada.');
    }

    public function testSituacaoInvalidaEIgnoradaComAviso(): void
    {
        $this->conta('joao', 'recepcao');

        $resposta = $this->actingAs($this->conta('chefe', 'administrador'))->get('contas?situacao=apagadas');

        $resposta->assertSee('Situação inválida.');
        $resposta->assertSee('joao@example.com');
    }

    private function conta(string $nome, string $grupo, bool $ativa = true): User
    {
        $usuarios = model(UserModel::class, false);
        $usuarios->save(new User(['username' => $nome, 'email' => $nome . '@example.com', 'active' => $ativa]));

        $conta = $usuarios->findById($usuarios->getInsertID());
        $conta->syncGroups($grupo);

        return $conta;
    }
}

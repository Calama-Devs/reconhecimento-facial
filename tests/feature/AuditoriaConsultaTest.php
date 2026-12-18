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
 * Consulta da auditoria: só com auditoria.consultar, com filtros e paginação.
 *
 * @internal
 */
final class AuditoriaConsultaTest extends CIUnitTestCase
{
    use AuthenticationTesting;
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $refresh   = true;
    protected $namespace = null;

    protected function setUp(): void
    {
        parent::setUp();

        // O paginador é compartilhado e guardaria a URL de uma requisição de outro teste.
        Services::resetSingle('pager');
    }

    public function testContaSemPermissaoNaoAbreAuditoria(): void
    {
        $resposta = $this->actingAs($this->conta('usuario'))->get('auditoria');

        $resposta->assertRedirect();
        $this->assertStringNotContainsString('auditoria', $resposta->getRedirectUrl() ?? '');
    }

    public function testContaSemPermissaoNaoVeAuditoriaNoMenu(): void
    {
        $resposta = $this->actingAs($this->conta('usuario'))->get('/');

        $resposta->assertDontSee('mdi-history');
    }

    public function testAdministradorVeEventosEMenu(): void
    {
        $this->registrar('cadastrar_teste', 'concluida', 'Cadastro de teste feito.');

        $resposta = $this->actingAs($this->conta('administrador'))->get('auditoria');

        $resposta->assertOK();
        $resposta->assertSee('Cadastro de teste feito.');
        $resposta->assertSee('mdi-history');
    }

    public function testFiltraPorResultado(): void
    {
        $this->registrar('cadastrar_teste', 'concluida', 'Evento concluído de teste.');
        $this->registrar('cadastrar_teste', 'recusada', 'Evento recusado de teste.');

        $resposta = $this->actingAs($this->conta('administrador'))->get('auditoria?resultado=recusada');

        $resposta->assertSee('Evento recusado de teste.');
        $resposta->assertDontSee('Evento concluído de teste.');
    }

    public function testFiltroInvalidoEIgnoradoComAviso(): void
    {
        $this->registrar('cadastrar_teste', 'concluida', 'Evento de teste.');

        $resposta = $this->actingAs($this->conta('administrador'))
            ->get('auditoria?data_inicio=ontem&resultado=talvez');

        $resposta->assertOK();
        $resposta->assertSee('Informe a data inicial no formato dd/mm/aaaa.');
        $resposta->assertSee('Resultado inválido.');
        $resposta->assertSee('Evento de teste.');
    }

    public function testPaginaDe25EmVinteECincoMantendoFiltros(): void
    {
        foreach (range(1, 30) as $numero) {
            $this->registrar('lote_teste', 'concluida', 'Evento em lote ' . $numero . '.');
        }

        $resposta = $this->actingAs($this->conta('administrador'))->get('auditoria?acao=lote_teste');

        $resposta->assertSee('Página 1 de 2');
        $resposta->assertSee('Evento em lote 30.');
        $resposta->assertDontSee('Evento em lote 5.');
        $this->assertMatchesRegularExpression(
            '#href="[^"]*acao=lote_teste[^"]*page=2|href="[^"]*page=2[^"]*acao=lote_teste#',
            (string) $resposta->getBody()
        );
    }

    private function registrar(string $acao, string $resultado, string $descricao): void
    {
        service('auditoria')->registrar([
            'modulo'        => 'testes',
            'usuario_id'    => null,
            'acao'          => $acao,
            'entidade_tipo' => 'teste',
            'descricao'     => $descricao,
            'resultado'     => $resultado,
        ]);
    }

    private function conta(string $grupo): User
    {
        $usuarios = model(UserModel::class);
        $nome     = 'consulta_' . $grupo;
        $usuarios->save(new User(['username' => $nome, 'email' => $nome . '@example.com']));

        $conta = $usuarios->findById($usuarios->getInsertID());
        $conta->syncGroups($grupo);

        return $conta;
    }
}

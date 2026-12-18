<?php

declare(strict_types=1);

namespace Tests\Database;

use App\Services\MenuService;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\Menu;

/**
 * O menu mostra só o que a conta pode acessar, no formato do Hub.
 *
 * @internal
 */
final class MenuServiceTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $migrateOnce = true;
    protected $namespace   = null;

    public function testContaSemPermissaoVeSoItensLivres(): void
    {
        $titulos = array_column($this->servico()->filtrarItensVisiveis($this->conta('usuario')), 'titulo');

        $this->assertSame(['Painel'], $titulos);
    }

    public function testContaComPermissaoVeItemRestrito(): void
    {
        $titulos = array_column($this->servico()->filtrarItensVisiveis($this->conta('administrador')), 'titulo');

        $this->assertSame(['Painel', 'Auditoria'], $titulos);
    }

    public function testCategoriaApareceSoNoPrimeiroItemDela(): void
    {
        $itens = $this->servico()->filtrarItensVisiveis($this->conta('administrador'));

        $this->assertSame('Menu', $itens[0]['categoria']);
        $this->assertSame('Administração', $itens[1]['categoria']);
    }

    public function testIgnoraItemIncompletoOuComRotaInexistente(): void
    {
        $itens = $this->servico()->filtrarItensVisiveis($this->conta('superadmin'));

        $this->assertNotContains('Sem ícone', array_column($itens, 'titulo'));
        $this->assertNotContains('Rota inexistente', array_column($itens, 'titulo'));
    }

    public function testSemLoginNaoHaItens(): void
    {
        $this->assertSame([], $this->servico()->itensVisiveis());
    }

    private function servico(): MenuService
    {
        $menu        = new Menu();
        $menu->itens = [
            [
                'categoria'   => 'Menu',
                'titulo'      => 'Painel',
                'rota'        => 'painel',
                'padraoAtivo' => '/',
                'icone'       => 'mdi mdi-home',
                'permissao'   => null,
            ],
            [
                'categoria'   => 'Administração',
                'titulo'      => 'Auditoria',
                'rota'        => 'login',
                'padraoAtivo' => 'auditoria*',
                'icone'       => 'mdi mdi-history',
                'permissao'   => 'auditoria.consultar',
            ],
            [
                'categoria'   => 'Administração',
                'titulo'      => 'Sem ícone',
                'rota'        => 'painel',
                'padraoAtivo' => 'x',
                'icone'       => '',
                'permissao'   => null,
            ],
            [
                'categoria'   => 'Administração',
                'titulo'      => 'Rota inexistente',
                'rota'        => 'nao.existe',
                'padraoAtivo' => 'x',
                'icone'       => 'mdi mdi-alert',
                'permissao'   => null,
            ],
        ];

        return new MenuService($menu);
    }

    private function conta(string $grupo): User
    {
        $usuarios = model(UserModel::class);
        $usuario  = $usuarios->where('username', 'menu_' . $grupo)->first();

        if ($usuario === null) {
            $usuarios->save(new User(['username' => 'menu_' . $grupo, 'email' => 'menu_' . $grupo . '@example.com']));
            $usuario = $usuarios->findById($usuarios->getInsertID());
            $usuario->syncGroups($grupo);
        }

        return $usuario;
    }
}

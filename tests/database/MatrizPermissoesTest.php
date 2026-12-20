<?php

declare(strict_types=1);

namespace Tests\Database;

use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\AuthGroups;

/**
 * A matriz aprovada em 18/12/2026: cada grupo tem exatamente estas permissões.
 * Em 19/12/2026, laboratorio.usar foi liberado para todos os grupos com tela, temporariamente.
 *
 * @internal
 */
final class MatrizPermissoesTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $migrateOnce = true;
    protected $namespace   = null;

    /**
     * @var array<string, list<string>>
     */
    private const MATRIZ_APROVADA = [
        'superadmin' => [
            'pessoas.consultar', 'pessoas.editar', 'faces.cadastrar', 'faces.consultar',
            'faces.excluir', 'faces.identificar', 'contas.consultar', 'contas.criar',
            'acessos.administrar', 'auditoria.consultar', 'laboratorio.usar', 'api.identificar',
        ],
        'administrador' => [
            'pessoas.consultar', 'pessoas.editar', 'faces.cadastrar', 'faces.consultar',
            'faces.excluir', 'faces.identificar', 'contas.consultar', 'contas.criar',
            'auditoria.consultar', 'laboratorio.usar',
        ],
        'recepcao'    => ['pessoas.consultar', 'faces.cadastrar', 'faces.identificar', 'laboratorio.usar'],
        'cadastrador' => ['pessoas.consultar', 'faces.cadastrar', 'laboratorio.usar'],
        'sistema'     => ['api.identificar'],
        'usuario'     => ['laboratorio.usar'],
    ];

    public function testCadaGrupoTemExatamenteAsPermissoesAprovadas(): void
    {
        $todasAsPermissoes = array_keys(config(AuthGroups::class)->permissions);

        foreach (self::MATRIZ_APROVADA as $grupo => $permitidas) {
            $usuario = $this->criarUsuarioNoGrupo($grupo);

            foreach ($todasAsPermissoes as $permissao) {
                $this->assertSame(
                    in_array($permissao, $permitidas, true),
                    $usuario->can($permissao),
                    "Grupo {$grupo}, permissão {$permissao}"
                );
            }
        }
    }

    public function testContaNovaEntraNoGrupoSoComOLaboratorio(): void
    {
        $configuracao = config(AuthGroups::class);

        $this->assertSame('usuario', $configuracao->defaultGroup);
        $this->assertSame(['laboratorio.usar'], $configuracao->matrix['usuario']);
    }

    public function testSoSuperadminAdministraAcessos(): void
    {
        foreach (array_keys(self::MATRIZ_APROVADA) as $grupo) {
            $usuario = $this->criarUsuarioNoGrupo($grupo);

            $this->assertSame($grupo === 'superadmin', $usuario->can('acessos.administrar'), "Grupo {$grupo}");
        }
    }

    public function testMatrizNaoUsaCuringaNemPermissaoNaoDeclarada(): void
    {
        $configuracao = config(AuthGroups::class);

        $this->assertSame(array_keys($configuracao->groups), array_keys($configuracao->matrix));

        foreach ($configuracao->matrix as $grupo => $permissoes) {
            foreach ($permissoes as $permissao) {
                $this->assertStringNotContainsString('*', $permissao, "Curinga no grupo {$grupo}");
                $this->assertArrayHasKey($permissao, $configuracao->permissions, "Grupo {$grupo}");
            }
        }
    }

    private function criarUsuarioNoGrupo(string $grupo): User
    {
        $usuarios = model(UserModel::class);
        $id       = $usuarios->insert(new User(['username' => 'teste_' . $grupo . '_' . bin2hex(random_bytes(3))]));
        $usuario  = $usuarios->findById($id);

        $usuario->syncGroups($grupo);

        return $usuario;
    }
}

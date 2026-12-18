<?php

declare(strict_types=1);

namespace Tests\Database;

use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;

/**
 * Proteções do AcessoService que não dependem da tela.
 *
 * @internal
 */
final class AcessoServiceTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $refresh   = true;
    protected $namespace = null;

    public function testSemPermissaoNaoAlteraNada(): void
    {
        $administrador = $this->conta('chefe', 'administrador');
        $alvo          = $this->conta('joao', 'usuario');

        $resultado = service('acessos')->alterarGrupos($administrador, (int) $alvo->id, ['superadmin']);

        $this->assertSame('SEM_PERMISSAO', $resultado['codigo']);
        $this->assertSame('SEM_PERMISSAO', service('acessos')->desativar($administrador, (int) $alvo->id)['codigo']);
        $this->assertSame(
            'SEM_PERMISSAO',
            service('acessos')->gerarNovaSenha($administrador, (int) $alvo->id)['codigo'],
        );
    }

    public function testNuncaDeixaOSistemaSemSuperadminAtivo(): void
    {
        $operador = $this->conta('raiz', 'superadmin');
        $outro    = $this->conta('vice', 'superadmin');

        // Operador inativo: o outro é o único superadmin ativo.
        model(UserModel::class, false)->update($operador->id, ['active' => 0]);

        $this->assertSame('ULTIMO_SUPERADMIN', service('acessos')->desativar($operador, (int) $outro->id)['codigo']);
        $this->assertSame(
            'ULTIMO_SUPERADMIN',
            service('acessos')->alterarGrupos($operador, (int) $outro->id, ['administrador'])['codigo'],
        );

        model(UserModel::class, false)->update($operador->id, ['active' => 1]);

        $this->assertTrue(service('acessos')->desativar($operador, (int) $outro->id)['sucesso']);
    }

    public function testGruposIguaisNaoGeramAuditoria(): void
    {
        $operador = $this->conta('raiz', 'superadmin');
        $alvo     = $this->conta('joao', 'recepcao');

        $resultado = service('acessos')->alterarGrupos($operador, (int) $alvo->id, ['recepcao']);

        $this->assertSame('SEM_ALTERACAO', $resultado['codigo']);
        $this->dontSeeInDatabase('eventos_auditoria', ['acao' => 'alterar_grupos']);
    }

    public function testContaInexistente(): void
    {
        $operador = $this->conta('raiz', 'superadmin');

        $this->assertSame('CONTA_INEXISTENTE', service('acessos')->reativar($operador, 999999)['codigo']);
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

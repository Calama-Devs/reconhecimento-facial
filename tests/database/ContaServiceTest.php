<?php

declare(strict_types=1);

namespace Tests\Database;

use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;

/**
 * Regras do ContaService que não dependem da tela.
 *
 * @internal
 */
final class ContaServiceTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $refresh   = true;
    protected $namespace = null;

    public function testSenhaTemporariaTemQuatroBlocosSemCaracteresAmbiguos(): void
    {
        $senhas = array_map(static fn (): string => service('contas')->gerarSenhaTemporaria(), range(1, 50));

        foreach ($senhas as $senha) {
            $this->assertMatchesRegularExpression('/\A[a-km-zA-HJ-NP-Z2-9]{5}(-[a-km-zA-HJ-NP-Z2-9]{5}){3}\z/', $senha);
            $this->assertDoesNotMatchRegularExpression('/[01lIoO]/', $senha);
        }

        $this->assertCount(50, array_unique($senhas));
    }

    public function testCriarContaConfereAPermissaoDeNovo(): void
    {
        $usuarios = model(UserModel::class, false);
        $usuarios->save(new User(['username' => 'cadastro', 'email' => 'cadastro@example.com', 'active' => true]));
        $operador = $usuarios->findById($usuarios->getInsertID());
        $operador->syncGroups('cadastrador');

        $resultado = service('contas')
            ->criarConta($operador, ['username' => 'intrusa', 'email' => 'intrusa@example.com']);

        $this->assertFalse($resultado['sucesso']);
        $this->assertSame('SEM_PERMISSAO', $resultado['codigo']);
        $this->dontSeeInDatabase('users', ['username' => 'intrusa']);
    }
}

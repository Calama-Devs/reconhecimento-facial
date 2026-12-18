<?php

declare(strict_types=1);

namespace Tests\Database;

use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;

/**
 * Regras do PessoaService que não dependem da tela.
 *
 * @internal
 */
final class PessoaServiceTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $refresh   = true;
    protected $namespace = null;

    public function testSemPermissaoOServiceRecusaMesmoChamadoDireto(): void
    {
        $resultado = service('pessoas')->criarPessoa($this->conta('cadastrador'), [
            'tipo' => 'aluno', 'nome' => 'Lara Pinto', 'matricula' => '2024LP01',
        ]);

        $this->assertSame('SEM_PERMISSAO', $resultado['codigo']);
        $this->dontSeeInDatabase('pessoas', ['nome' => 'Lara Pinto']);
    }

    public function testNormalizarMantemSoOCampoChaveDoTipo(): void
    {
        $normalizado = service('pessoas')->normalizar([
            'tipo' => 'servidor', 'nome' => "  Mário \t Alves ", 'matricula' => '2024MA01', 'siape' => ' 7654321 ',
        ]);

        $this->assertSame(
            ['tipo' => 'servidor', 'nome' => 'Mário Alves', 'matricula' => null, 'siape' => '7654321'],
            $normalizado,
        );
    }

    public function testAlterarPessoaInexistenteERecusado(): void
    {
        $resultado = service('pessoas')->alterarPessoa($this->conta('administrador'), 999, [
            'tipo' => 'aluno', 'nome' => 'Ninguém', 'matricula' => '2024NN01', 'situacao' => 'ativa',
        ]);

        $this->assertSame('PESSOA_INEXISTENTE', $resultado['codigo']);
    }

    private function conta(string $grupo): User
    {
        $usuarios = model(UserModel::class, false);
        $usuarios->save(new User([
            'username' => 'membro_' . $grupo,
            'email'    => $grupo . '@example.com',
            'password' => 'Senha-de-teste-bem-longa-42',
            'active'   => true,
        ]));
        $conta = $usuarios->findById($usuarios->getInsertID());
        $conta->addGroup($grupo);

        return $conta;
    }
}

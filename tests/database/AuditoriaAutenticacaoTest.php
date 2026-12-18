<?php

declare(strict_types=1);

namespace Tests\Database;

use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;

/**
 * Login, falha de login e logout entram na auditoria, sem dados pessoais na descrição.
 *
 * @internal
 */
final class AuditoriaAutenticacaoTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    private const EMAIL = 'ana.auditoria@example.com';
    private const SENHA = 'trilha-cacau-Rondonia-47';

    protected $refresh   = true;
    protected $namespace = null;

    public function testLoginCertoRegistraEntradaConcluida(): void
    {
        $conta = $this->criarConta();

        $this->assertTrue(auth()->attempt(['email' => self::EMAIL, 'password' => self::SENHA])->isOK());

        $this->seeInDatabase('eventos_auditoria', [
            'modulo'      => 'autenticacao',
            'acao'        => 'entrar',
            'resultado'   => 'concluida',
            'usuario_id'  => $conta->id,
            'entidade_id' => (string) $conta->id,
        ]);
    }

    public function testSenhaErradaRegistraRecusaSemExporOEmail(): void
    {
        $conta = $this->criarConta();

        $this->assertFalse(auth()->attempt(['email' => self::EMAIL, 'password' => 'senha-errada'])->isOK());

        $evento = $this->eventoMaisRecente();
        $this->assertSame('recusada', $evento['resultado']);
        $this->assertNull($evento['usuario_id']);
        $this->assertSame((string) $conta->id, $evento['entidade_id']);
        $this->assertStringNotContainsString(self::EMAIL, $evento['descricao']);
        $this->assertStringNotContainsString('senha-errada', $evento['descricao']);
    }

    public function testEmailInexistenteRegistraRecusaSemConta(): void
    {
        auth()->attempt(['email' => 'ninguem@example.com', 'password' => 'qualquer-coisa']);

        $evento = $this->eventoMaisRecente();
        $this->assertSame('recusada', $evento['resultado']);
        $this->assertNull($evento['entidade_id']);
    }

    public function testLogoutRegistraSaida(): void
    {
        $conta = $this->criarConta();
        auth()->attempt(['email' => self::EMAIL, 'password' => self::SENHA]);

        auth()->logout();

        $evento = $this->eventoMaisRecente();
        $this->assertSame('sair', $evento['acao']);
        $this->assertSame((string) $conta->id, $evento['usuario_id']);
        $this->assertTrue(service('auditoria')->verificarCadeia()['sucesso']);
    }

    private function criarConta(): User
    {
        $usuarios = model(UserModel::class);
        $usuarios->save(new User(['username' => 'ana.auditoria', 'email' => self::EMAIL, 'password' => self::SENHA]));

        $conta = $usuarios->findById($usuarios->getInsertID());
        $conta->activate();

        return $conta;
    }

    /**
     * @return array<string, string|null>
     */
    private function eventoMaisRecente(): array
    {
        return $this->db->table('eventos_auditoria')->orderBy('id', 'DESC')->get(1)->getRowArray();
    }
}

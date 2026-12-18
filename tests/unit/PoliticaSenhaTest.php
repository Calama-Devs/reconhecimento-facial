<?php

declare(strict_types=1);

namespace Tests\Unit;

use CodeIgniter\Shield\Authentication\Passwords;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Senha forte: no mínimo 12 caracteres, fora do dicionário de senhas comuns
 * e sem repetir dados da própria conta.
 *
 * @internal
 */
final class PoliticaSenhaTest extends CIUnitTestCase
{
    public function testRecusaSenhaComMenosDe12Caracteres(): void
    {
        $this->assertFalse($this->senhas()->check('Ab3$kq9!zPw', $this->usuario())->isOK());
    }

    public function testRecusaSenhaComum(): void
    {
        $this->assertFalse($this->senhas()->check('password1234', $this->usuario())->isOK());
    }

    public function testRecusaSenhaComONomeDoUsuario(): void
    {
        $this->assertFalse($this->senhas()->check('maria.souza2026!', $this->usuario())->isOK());
    }

    public function testAceitaSenhaLongaEIncomum(): void
    {
        $this->assertTrue($this->senhas()->check('trilha-cacau-Rondonia-47', $this->usuario())->isOK());
    }

    private function senhas(): Passwords
    {
        return service('passwords');
    }

    private function usuario(): User
    {
        return new User(['username' => 'maria.souza', 'email' => 'maria.souza@example.com']);
    }
}

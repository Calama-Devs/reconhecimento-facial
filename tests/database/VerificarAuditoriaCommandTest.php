<?php

declare(strict_types=1);

namespace Tests\Database;

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\StreamFilterTrait;

/**
 * @internal
 */
final class VerificarAuditoriaCommandTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use StreamFilterTrait;

    protected $refresh   = true;
    protected $namespace = null;

    public function testCadeiaIntegraSaiComSucesso(): void
    {
        $this->registrarDois();

        $codigo = service('commands')->run('auditoria:verificar', []);

        $this->assertSame(EXIT_SUCCESS, $codigo);
        $this->assertStringContainsString('Eventos conferidos: 2.', $this->getStreamFilterBuffer());
    }

    public function testCadeiaAdulteradaSaiComErro(): void
    {
        $this->registrarDois();
        $this->db->query('DROP TRIGGER ' . $this->db->prefixTable('eventos_auditoria_impede_alteracao'));
        $this->db->table('eventos_auditoria')->where('id', 1)->update(['resultado' => 'recusada']);

        $codigo = service('commands')->run('auditoria:verificar', []);

        $this->assertSame(EXIT_ERROR, $codigo);
        $this->assertStringContainsString('EVENTO_ALTERADO', $this->getStreamFilterBuffer());
    }

    private function registrarDois(): void
    {
        foreach (['primeira', 'segunda'] as $acao) {
            service('auditoria')->registrar([
                'modulo'        => 'testes',
                'acao'          => $acao,
                'entidade_tipo' => 'teste',
                'descricao'     => 'Evento de teste.',
                'resultado'     => 'concluida',
            ]);
        }
    }
}

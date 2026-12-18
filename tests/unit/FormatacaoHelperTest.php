<?php

declare(strict_types=1);

namespace Tests\Unit;

use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class FormatacaoHelperTest extends CIUnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        helper('formatacao');
    }

    public function testFormataDataComMicrossegundos(): void
    {
        $this->assertSame('18/12/2026 11:46:33', data_hora_br('2026-12-18 11:46:33.685094'));
    }

    public function testFormataDataSemMicrossegundos(): void
    {
        $this->assertSame('01/02/2027 08:05:09', data_hora_br('2027-02-01 08:05:09'));
    }

    public function testTextoInvalidoOuVazioVoltaVazio(): void
    {
        $this->assertSame('', data_hora_br('ontem'));
        $this->assertSame('', data_hora_br(''));
        $this->assertSame('', data_hora_br(null));
    }
}

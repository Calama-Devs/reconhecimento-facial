<?php

declare(strict_types=1);

namespace Tests\Unit;

use CodeIgniter\Test\CIUnitTestCase;

/**
 * Percentis e resumo de tempos do laboratório.
 *
 * @internal
 */
final class EstatisticaHelperTest extends CIUnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        helper('estatistica');
    }

    public function testPercentilPeloPostoMaisProximo(): void
    {
        $valores = range(1, 100);
        shuffle($valores);

        $this->assertSame(50.0, percentil($valores, 50));
        $this->assertSame(95.0, percentil($valores, 95));
        $this->assertSame(100.0, percentil($valores, 100));
        $this->assertSame(1.0, percentil($valores, 0));
    }

    public function testPercentilDePoucosValores(): void
    {
        $this->assertSame(20.0, percentil([40, 10, 30, 20], 50));
        $this->assertSame(40.0, percentil([40, 10, 30, 20], 95));
        $this->assertSame(7.5, percentil([7.5], 95));
    }

    public function testListaVaziaDaZero(): void
    {
        $this->assertSame(0.0, percentil([], 95));
        $this->assertSame(['p50' => 0.0, 'p95' => 0.0, 'maior' => 0.0, 'media' => 0.0], resumir_tempos([]));
    }

    public function testResumoArredondaAUmaCasa(): void
    {
        $this->assertSame(
            ['p50' => 12.3, 'p95' => 40.0, 'maior' => 40.0, 'media' => 18.4],
            resumir_tempos([12.34, 10.0, 11.26, 40.0, 18.44]),
        );
    }
}

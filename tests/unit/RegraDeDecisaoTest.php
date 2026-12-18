<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\IdentificacaoService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Regra de decisão da identificação: limiar e margem sobre a segunda pessoa mais parecida.
 *
 * @internal
 */
final class RegraDeDecisaoTest extends CIUnitTestCase
{
    public function testReconheceQuandoPassaDoLimiarEDaMargem(): void
    {
        $decisao = IdentificacaoService::decidir(
            1,
            [$this->candidato(7, 0.62), $this->candidato(9, 0.30)],
            0.363,
            0.05,
        );

        $this->assertSame('reconhecido', $decisao['decisao']);
        $this->assertSame(7, $decisao['pessoaId']);
        $this->assertSame(0.62, $decisao['similaridade']);
        $this->assertSame(0.30, $decisao['similaridadeSegunda']);
    }

    public function testReconheceComUmaPessoaSoNoIndice(): void
    {
        $decisao = IdentificacaoService::decidir(1, [$this->candidato(7, 0.40)], 0.363, 0.05);

        $this->assertSame('reconhecido', $decisao['decisao']);
        $this->assertNull($decisao['similaridadeSegunda']);
    }

    public function testNaoReconheceAbaixoDoLimiar(): void
    {
        $decisao = IdentificacaoService::decidir(
            1,
            [$this->candidato(7, 0.36), $this->candidato(9, 0.10)],
            0.363,
            0.05,
        );

        $this->assertSame('desconhecido', $decisao['decisao']);
        $this->assertNull($decisao['pessoaId']);
        $this->assertSame(0.36, $decisao['similaridade']);
    }

    public function testEAmbiguoQuandoASegundaPessoaEstaPerto(): void
    {
        $decisao = IdentificacaoService::decidir(
            1,
            [$this->candidato(7, 0.55), $this->candidato(9, 0.52)],
            0.363,
            0.05,
        );

        $this->assertSame('ambiguo', $decisao['decisao']);
        $this->assertSame(7, $decisao['pessoaId']);
    }

    public function testMargemExataReconheceSemErroDeArredondamento(): void
    {
        $decisao = IdentificacaoService::decidir(
            1,
            [$this->candidato(7, 0.46), $this->candidato(9, 0.41)],
            0.363,
            0.05,
        );

        $this->assertSame('reconhecido', $decisao['decisao']);
    }

    public function testLimiarExatoReconhece(): void
    {
        $decisao = IdentificacaoService::decidir(1, [$this->candidato(7, 0.363)], 0.363, 0.05);

        $this->assertSame('reconhecido', $decisao['decisao']);
    }

    public function testSemRostoNaImagem(): void
    {
        $decisao = IdentificacaoService::decidir(0, [], 0.363, 0.05);

        $this->assertSame('sem_rosto', $decisao['decisao']);
        $this->assertNull($decisao['similaridade']);
    }

    public function testIndiceVazioNaoReconhece(): void
    {
        $decisao = IdentificacaoService::decidir(1, [], 0.363, 0.05);

        $this->assertSame('desconhecido', $decisao['decisao']);
        $this->assertNull($decisao['similaridade']);
    }

    /**
     * @return array{pessoa_id: int, foto_id: int, similaridade: float}
     */
    private function candidato(int $pessoaId, float $similaridade): array
    {
        return ['pessoa_id' => $pessoaId, 'foto_id' => $pessoaId * 10, 'similaridade' => $similaridade];
    }
}

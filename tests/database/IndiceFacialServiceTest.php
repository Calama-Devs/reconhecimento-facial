<?php

declare(strict_types=1);

namespace Tests\Database;

use App\Models\FotoFacialModel;
use App\Models\PessoaModel;
use App\Services\IndiceFacialService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\StreamFilterTrait;
use Config\Database;
use Config\Services;
use Tests\Support\MotorFalso;

/**
 * Sincronização do índice do motor com o banco e o comando facial:sincronizar.
 *
 * @internal
 */
final class IndiceFacialServiceTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use StreamFilterTrait;

    protected $refresh   = true;
    protected $namespace = null;

    private MotorFalso $motor;
    private IndiceFacialService $indice;

    protected function setUp(): void
    {
        parent::setUp();

        $this->motor  = new MotorFalso();
        $this->indice = new IndiceFacialService($this->motor, Database::connect($this->DBGroup));
    }

    protected function tearDown(): void
    {
        Services::resetSingle('motorReconhecimento');
        Services::resetSingle('indiceFacial');

        parent::tearDown();
    }

    public function testAssinaturaIgualADoServicoFacial(): void
    {
        // Mesmo cálculo do indice.py: ids em ordem numérica, separados por vírgula.
        $this->assertSame(hash('sha256', '2,3,10'), IndiceFacialService::assinatura([10, 2, 3]));
        $this->assertSame(hash('sha256', ''), IndiceFacialService::assinatura([]));
    }

    public function testEnviaSoAsFotosQueDevemSerReconhecidas(): void
    {
        $ativa    = $this->pessoa('Ana Souza', '2024AS01');
        $inativa  = $this->pessoa('Bia Lima', '2024BL01', 'inativa');
        $excluida = $this->pessoa('Caio Reis', '2024CR01');

        $valida       = $this->foto($ativa);
        $segunda      = $this->foto($ativa);
        $desativada   = $this->foto($ativa, ['ativa' => 0]);
        $deOutroModelo = $this->foto($ativa, ['modelo' => 'Modelo antigo']);
        $quebrada     = $this->foto($ativa, ['vetor' => 'curto']);
        $this->foto($inativa);
        $this->foto($excluida);
        model(PessoaModel::class, false)->delete($excluida);

        $resultado = $this->indice->sincronizar();

        $this->assertTrue($resultado['sucesso']);
        $this->assertSame('SINCRONIZADO', $resultado['codigo']);
        $this->assertSame([$valida, $segunda], array_keys($this->motor->indice));
        $this->assertSame(1, $resultado['pessoas']);
        $this->assertSame(1, $resultado['outroModelo']);
        $this->assertSame(1, $resultado['invalidos']);
        $this->assertNotContains($desativada, array_keys($this->motor->indice));
        $this->assertNotContains($deOutroModelo, array_keys($this->motor->indice));
        $this->assertNotContains($quebrada, array_keys($this->motor->indice));
    }

    public function testNaoReenviaQuandoOIndiceJaEstaIgual(): void
    {
        $this->foto($this->pessoa('Davi Melo', '2024DM01'));
        $this->indice->sincronizar();
        $this->motor->chamadas = [];

        $resultado = $this->indice->sincronizar();

        $this->assertSame('JA_SINCRONIZADO', $resultado['codigo']);
        $this->assertSame(['situacao'], $this->motor->chamadas);

        $this->indice->sincronizar(true);
        $this->assertSame(['situacao', 'situacao', 'substituirIndice'], $this->motor->chamadas);
    }

    public function testReenviaQuandoOServicoReiniciouVazio(): void
    {
        $foto = $this->foto($this->pessoa('Eva Prado', '2024EP01'));
        $this->indice->sincronizar();

        $this->motor->indice = [];
        $resultado           = $this->indice->sincronizar();

        $this->assertSame('SINCRONIZADO', $resultado['codigo']);
        $this->assertSame([$foto], array_keys($this->motor->indice));
    }

    public function testServicoForaDoArDevolveErroSemQuebrar(): void
    {
        $this->motor->foraDoAr = true;

        $resultado = $this->indice->sincronizar();

        $this->assertFalse($resultado['sucesso']);
        $this->assertSame('SERVICO_INDISPONIVEL', $resultado['codigo']);
    }

    public function testComandoInformaOResultadoESaiComErroSeOServicoNaoResponde(): void
    {
        $this->foto($this->pessoa('Fábio Nunes', '2024FN01'));
        Services::injectMock('motorReconhecimento', $this->motor);
        Services::resetSingle('indiceFacial');

        $this->assertSame(EXIT_SUCCESS, service('commands')->run('facial:sincronizar', []));
        $this->assertStringContainsString('Vetores: 1. Pessoas: 1.', $this->getStreamFilterBuffer());

        $this->motor->foraDoAr = true;
        $this->resetStreamFilterBuffer();

        $this->assertSame(EXIT_ERROR, service('commands')->run('facial:sincronizar', []));
        $this->assertStringContainsString('SERVICO_INDISPONIVEL', $this->getStreamFilterBuffer());
    }

    private function pessoa(string $nome, string $matricula, string $situacao = 'ativa'): int
    {
        return (int) model(PessoaModel::class, false)->insert([
            'tipo'      => 'aluno',
            'nome'      => $nome,
            'matricula' => $matricula,
            'situacao'  => $situacao,
        ]);
    }

    /**
     * @param array<string, int|string> $campos
     */
    private function foto(int $pessoaId, array $campos = []): int
    {
        return (int) model(FotoFacialModel::class, false)->insert($campos + [
            'pessoa_id'   => $pessoaId,
            'arquivo'     => bin2hex(random_bytes(16)) . '.foto',
            'hash_sha256' => hash('sha256', random_bytes(8)),
            'origem'      => 'webcam',
            'qualidade'   => '{}',
            'modelo'      => 'SFace 2021dec',
            'vetor'       => random_bytes(512),
            'ativa'       => 1,
        ]);
    }
}

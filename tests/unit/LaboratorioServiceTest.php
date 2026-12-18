<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Libraries\CofreFotos;
use App\Services\LaboratorioService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\StreamFilterTrait;
use Config\Fotos;
use Config\Reconhecimento;
use Config\Services;
use Tests\Support\MotorFalso;

/**
 * Medição de carga: aquecimento descartado, resumo dos tempos, meta e erros.
 *
 * @internal
 */
final class LaboratorioServiceTest extends CIUnitTestCase
{
    use StreamFilterTrait;

    private MotorFalso $motor;
    private Reconhecimento $regra;
    private LaboratorioService $laboratorio;

    protected function setUp(): void
    {
        parent::setUp();

        $fotos             = new Fotos();
        $fotos->chave      = str_repeat('ef', 32);
        $this->motor       = new MotorFalso();
        $this->regra       = new Reconhecimento();
        $this->laboratorio = new LaboratorioService(new CofreFotos($fotos), $this->motor, $this->regra);
    }

    protected function tearDown(): void
    {
        Services::resetSingle('laboratorio');

        parent::tearDown();
    }

    public function testMedeDescartandoOAquecimento(): void
    {
        $this->motor->identificacoes = array_map(
            static fn (int $vez): array => ['tempos' => ['total' => (float) $vez, 'chamada' => $vez + 2.0]],
            range(1, 13),
        );

        $resultado = $this->laboratorio->medirCarga($this->imagem(), 10);

        $this->assertTrue($resultado['sucesso']);
        $this->assertSame(10, $resultado['quantidade']);
        $this->assertCount(13, $this->motor->chamadas);
        // As 3 primeiras (1, 2 e 3 ms) ficam de fora: sobra de 4 a 13.
        $this->assertSame(['p50' => 8.0, 'p95' => 13.0, 'maior' => 13.0, 'media' => 8.5], $resultado['servico']);
        $this->assertSame(15.0, $resultado['chamada']['maior']);
        $this->assertSame(['desconhecido' => 10], $resultado['decisoes']);
        $this->assertTrue($resultado['dentroDaMeta']);
    }

    public function testAvisaQuandoPassaDaMeta(): void
    {
        $this->regra->metaServidorP95 = 0.0;

        $resultado = $this->laboratorio->medirCarga($this->imagem(), 5);

        $this->assertFalse($resultado['dentroDaMeta']);
    }

    public function testRecusaQuantidadeForaDaFaixa(): void
    {
        $this->assertSame('QUANTIDADE_INVALIDA', $this->laboratorio->medirCarga($this->imagem(), 0)['codigo']);
        $this->assertSame('QUANTIDADE_INVALIDA', $this->laboratorio->medirCarga($this->imagem(), 10001)['codigo']);
        $this->assertSame([], $this->motor->chamadas);
    }

    public function testRecusaArquivoQueNaoEImagem(): void
    {
        $resultado = $this->laboratorio->medirCarga('nao e imagem', 5);

        $this->assertFalse($resultado['sucesso']);
        $this->assertSame('validacao', $resultado['tipo']);
    }

    public function testComandoMostraOResumoEFalhaSemServico(): void
    {
        Services::injectMock('laboratorio', $this->laboratorio);
        $arquivo = tempnam(sys_get_temp_dir(), 'carga');
        file_put_contents($arquivo, $this->imagem());

        try {
            $codigo = service('commands')->run('laboratorio:carga', ['quantidade' => '4', 'imagem' => $arquivo]);
            $this->assertSame(EXIT_SUCCESS, $codigo);
            $this->assertStringContainsString('Servidor (PHP e serviço)', $this->getStreamFilterBuffer());
            $this->assertStringContainsString('Dentro da meta.', $this->getStreamFilterBuffer());

            $this->motor->foraDoAr = true;
            $codigo = service('commands')->run('laboratorio:carga', ['quantidade' => '4', 'imagem' => $arquivo]);
            $this->assertSame(EXIT_ERROR, $codigo);
            $this->assertStringContainsString('SERVICO_INDISPONIVEL', $this->getStreamFilterBuffer());
        } finally {
            unlink($arquivo);
        }
    }

    public function testComandoRecusaImagemQueNaoExiste(): void
    {
        $codigo = service('commands')->run('laboratorio:carga', ['imagem' => WRITEPATH . 'nao-existe.png']);

        $this->assertSame(EXIT_USER_INPUT, $codigo);
        $this->assertStringContainsString('IMAGEM_AUSENTE', $this->getStreamFilterBuffer());
    }

    private function imagem(): string
    {
        $imagem = imagecreatetruecolor(400, 400);
        ob_start();
        imagejpeg($imagem);

        return (string) ob_get_clean();
    }
}

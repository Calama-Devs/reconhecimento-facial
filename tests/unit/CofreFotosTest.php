<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Libraries\CofreFotos;
use App\Libraries\FotoRecusada;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Fotos;
use LogicException;
use RuntimeException;

/**
 * Fotos conferidas pelo conteúdo, regravadas sem metadados e guardadas criptografadas.
 *
 * @internal
 */
final class CofreFotosTest extends CIUnitTestCase
{
    private Fotos $configuracao;
    private CofreFotos $cofre;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configuracao        = new Fotos();
        $this->configuracao->chave = str_repeat('ab', 32);
        $this->configuracao->pasta = WRITEPATH . 'fotos-de-teste-' . bin2hex(random_bytes(4));
        $this->cofre               = new CofreFotos($this->configuracao);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->configuracao->pasta . '/*') ?: [] as $arquivo) {
            unlink($arquivo);
        }

        if (is_dir($this->configuracao->pasta)) {
            rmdir($this->configuracao->pasta);
        }

        parent::tearDown();
    }

    public function testRegravaJpegSemOsMetadadosExif(): void
    {
        $original = $this->comExif($this->imagem(400, 300, 'jpeg'), 'Celular-do-Fulano');

        $this->assertSame(IMAGETYPE_JPEG, getimagesizefromstring($original)[2]);
        $this->assertStringContainsString('Celular-do-Fulano', $original);

        $preparada = $this->cofre->prepararImagem($original);

        $this->assertStringNotContainsString('Celular-do-Fulano', $preparada['imagem']);
        $this->assertStringNotContainsString('Exif', $preparada['imagem']);
        $this->assertSame([400, 300], [$preparada['largura'], $preparada['altura']]);
        $this->assertSame(IMAGETYPE_JPEG, getimagesizefromstring($preparada['imagem'])[2]);
        $this->assertSame(hash('sha256', $preparada['imagem']), $preparada['hash']);
    }

    public function testPngViraJpegEImagemGrandeEReduzida(): void
    {
        $preparada = $this->cofre->prepararImagem($this->imagem(2000, 1000, 'png'));

        $this->assertSame([1280, 640], [$preparada['largura'], $preparada['altura']]);
        $this->assertStringStartsWith("\xFF\xD8\xFF", $preparada['imagem']);
    }

    public function testRecusaOQueNaoEImagemMesmoComNomeDeJpeg(): void
    {
        $this->assertRecusa('FORMATO_INVALIDO', "\xFF\xD8\xFF<?php echo 'oi';");
        $this->assertRecusa('FORMATO_INVALIDO', $this->imagem(300, 300, 'gif'));
        $this->assertRecusa('FOTO_AUSENTE', '');
    }

    public function testRecusaTamanhoEDimensoesForaDosLimites(): void
    {
        $this->assertRecusa('FOTO_PEQUENA_DEMAIS', $this->imagem(100, 300, 'jpeg'));

        $this->configuracao->ladoMaximo = 500;
        $this->assertRecusa('FOTO_GRANDE_DEMAIS', $this->imagem(600, 300, 'jpeg'));

        $this->configuracao->tamanhoMaximo = 100;
        $this->assertRecusa('FOTO_PESADA_DEMAIS', $this->imagem(300, 300, 'jpeg'));
    }

    public function testGuardaCriptografadoELeDeVolta(): void
    {
        $imagem  = $this->cofre->prepararImagem($this->imagem(300, 300, 'jpeg'))['imagem'];
        $arquivo = $this->cofre->guardar($imagem);
        $gravado = (string) file_get_contents($this->configuracao->pasta . '/' . $arquivo);

        $this->assertMatchesRegularExpression('/\A[0-9a-f]{32}\.foto\z/', $arquivo);
        $this->assertStringStartsWith('RFF1', $gravado);
        $this->assertStringNotContainsString("\xFF\xD8\xFF", $gravado);
        $this->assertSame($imagem, $this->cofre->ler($arquivo));
    }

    public function testArquivoAdulteradoOuTrocadoDeNomeNaoAbre(): void
    {
        $arquivo = $this->cofre->guardar('imagem qualquer');
        $caminho = $this->configuracao->pasta . '/' . $arquivo;

        $trocado = str_repeat('0', 32) . '.foto';
        copy($caminho, $this->configuracao->pasta . '/' . $trocado);

        $conteudo     = (string) file_get_contents($caminho);
        $conteudo[40] = chr(ord($conteudo[40]) ^ 1);
        file_put_contents($caminho, $conteudo);

        foreach ([$arquivo, $trocado] as $nome) {
            try {
                $this->cofre->ler($nome);
                $this->fail('Deveria recusar ' . $nome);
            } catch (RuntimeException $erro) {
                $this->assertSame('Foto adulterada ou gravada com outra chave.', $erro->getMessage());
            }
        }
    }

    public function testOutraChaveNaoAbre(): void
    {
        $arquivo = $this->cofre->guardar('imagem qualquer');

        $this->configuracao->chave = str_repeat('cd', 32);

        $this->expectException(RuntimeException::class);
        $this->cofre->ler($arquivo);
    }

    public function testNomeForaDoPadraoNaoChegaAoDisco(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Nome de arquivo de foto inválido.');

        $this->cofre->apagar('../../.env');
    }

    public function testApagaOArquivo(): void
    {
        $arquivo = $this->cofre->guardar('imagem qualquer');

        $this->assertTrue($this->cofre->apagar($arquivo));
        $this->assertFileDoesNotExist($this->configuracao->pasta . '/' . $arquivo);
        $this->assertTrue($this->cofre->apagar($arquivo));
    }

    public function testSemChaveNaoGrava(): void
    {
        $this->configuracao->chave = '';

        $this->expectException(LogicException::class);
        $this->cofre->guardar('imagem qualquer');
    }

    private function assertRecusa(string $codigo, string $conteudo): void
    {
        try {
            $this->cofre->prepararImagem($conteudo);
            $this->fail('Deveria recusar com ' . $codigo);
        } catch (FotoRecusada $erro) {
            $this->assertSame($codigo, $erro->codigo);
        }
    }

    private function imagem(int $largura, int $altura, string $formato): string
    {
        $imagem = imagecreatetruecolor($largura, $altura);
        $meioX  = intdiv($largura, 2);
        $meioY  = intdiv($altura, 2);
        imagefilledellipse($imagem, $meioX, $meioY, $meioX, $meioY, 0xC08060);

        ob_start();
        match ($formato) {
            'jpeg' => imagejpeg($imagem),
            'png'  => imagepng($imagem),
            default => imagegif($imagem),
        };

        return (string) ob_get_clean();
    }

    /**
     * Insere um segmento APP1 (Exif) logo depois do início do JPEG.
     */
    private function comExif(string $jpeg, string $texto): string
    {
        $dados = "Exif\0\0" . $texto;

        return substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($dados) + 2) . $dados . substr($jpeg, 2);
    }
}

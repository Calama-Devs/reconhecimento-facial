<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Reconhecimento\ImagemRecusada;
use App\Reconhecimento\MotorIndisponivel;
use App\Reconhecimento\MotorServicoFacial;
use CodeIgniter\HTTP\Response;
use CodeIgniter\HTTP\URI;
use CodeIgniter\Test\CIUnitTestCase;
use Config\App;
use Config\ServicoFacial;
use Tests\Support\ClienteHttpFalso;

/**
 * Conversa do app com o serviço facial, sem o serviço de verdade.
 *
 * @internal
 */
final class MotorServicoFacialTest extends CIUnitTestCase
{
    private const JPEG = "\xFF\xD8\xFF\xE0conteudo";

    private ClienteHttpFalso $cliente;
    private MotorServicoFacial $motor;

    protected function setUp(): void
    {
        parent::setUp();

        $configuracao           = new ServicoFacial();
        $configuracao->endereco = 'http://127.0.0.1:8765/';
        $configuracao->chave    = str_repeat('k', 40);

        $this->cliente = new ClienteHttpFalso(new App(), new URI('http://127.0.0.1:8765/'), new Response(new App()));
        $this->motor   = new MotorServicoFacial($configuracao, $this->cliente);
    }

    public function testSituacaoEnviaAChaveERespeitaOTempoLimite(): void
    {
        $this->cliente->responder(200, [
            'situacao' => 'ok',
            'modelos'  => ['deteccao' => 'YuNet 2023mar', 'reconhecimento' => 'SFace 2021dec'],
            'indice'   => ['vetores' => 3, 'pessoas' => 2, 'assinatura' => 'abc'],
        ]);

        $situacao = $this->motor->situacao();

        $this->assertSame(
            ['modelo' => 'SFace 2021dec', 'indice' => ['vetores' => 3, 'pessoas' => 2, 'assinatura' => 'abc']],
            $situacao,
        );
        $this->assertSame('http://127.0.0.1:8765/saude', $this->cliente->curl_options[CURLOPT_URL]);
        $this->assertContains(
            'X-Chave-Servico: ' . str_repeat('k', 40),
            $this->cliente->curl_options[CURLOPT_HTTPHEADER],
        );
        $this->assertSame(2000.0, (float) $this->cliente->curl_options[CURLOPT_TIMEOUT_MS]);
    }

    public function testAnalisarDevolveOVetorEmBytesEOsTempos(): void
    {
        $vetor = pack('g*', ...array_fill(0, 128, 0.5));
        $this->cliente->responder(200, [
            'rostos'    => 1,
            'rosto'     => ['caixa' => ['x' => 1, 'y' => 2, 'largura' => 30, 'altura' => 40], 'confianca' => 0.98],
            'qualidade' => ['nitidez' => 120.5],
            'modelo'    => 'SFace 2021dec',
            'vetor'     => base64_encode($vetor),
            'tempos'    => ['deteccao' => 3.2, 'total' => 6.1],
        ]);

        $analise = $this->motor->analisar(self::JPEG);

        $this->assertSame($vetor, $analise['vetor']);
        $this->assertSame(1, $analise['rostos']);
        $this->assertSame(6.1, $analise['tempos']['total']);
        $this->assertArrayHasKey('chamada', $analise['tempos']);
        $this->assertContains('Content-Type: image/jpeg', $this->cliente->curl_options[CURLOPT_HTTPHEADER]);
        $this->assertSame(self::JPEG, $this->cliente->curl_options[CURLOPT_POSTFIELDS]);
    }

    public function testIdentificarLimitaAQuantidadeEConverteOsCandidatos(): void
    {
        $this->cliente->responder(200, [
            'rostos'     => 1,
            'rosto'      => null,
            'qualidade'  => null,
            'modelo'     => 'SFace 2021dec',
            'candidatos' => [['pessoa_id' => 7, 'foto_id' => 21, 'similaridade' => 0.81]],
            'tempos'     => ['busca' => 0.2],
        ]);

        $identificacao = $this->motor->identificar(self::JPEG, 50);

        $this->assertSame(
            [['pessoa_id' => 7, 'foto_id' => 21, 'similaridade' => 0.81]],
            $identificacao['candidatos'],
        );
        $this->assertStringEndsWith('/identificar?quantidade=10', $this->cliente->curl_options[CURLOPT_URL]);
    }

    public function testImagemQueNaoEJpegNemPngNemSaiDoPhp(): void
    {
        try {
            $this->motor->analisar('GIF89a...');
            $this->fail('Deveria recusar a imagem.');
        } catch (ImagemRecusada $erro) {
            $this->assertSame('FORMATO_INVALIDO', $erro->codigo);
        }

        $this->assertNull($this->cliente->curl_options);
    }

    public function testRecusaDoServicoViraImagemRecusadaComOCodigo(): void
    {
        $this->cliente->responder(422, [
            'detail' => ['codigo' => 'IMAGEM_ILEGIVEL', 'mensagem' => 'Não deu para ler.'],
        ]);

        $this->expectException(ImagemRecusada::class);
        $this->expectExceptionMessage('Não deu para ler.');

        $this->motor->analisar(self::JPEG);
    }

    public function testVetorRecusadoNoIndiceNaoPareceRecusaDeImagem(): void
    {
        $this->cliente->responder(422, ['detail' => ['codigo' => 'VETOR_INVALIDO', 'mensagem' => 'Foto 5: tamanho.']]);

        $this->expectException(MotorIndisponivel::class);
        $this->expectExceptionMessage('VETOR_INVALIDO');

        $this->motor->adicionarAoIndice([
            ['foto_id' => 5, 'pessoa_id' => 2, 'modelo' => 'SFace 2021dec', 'vetor' => 'curto'],
        ]);
    }

    public function testChaveRecusadaViraMotorIndisponivel(): void
    {
        $this->cliente->responder(401, ['detail' => 'Chave do serviço ausente ou incorreta.']);

        $this->expectException(MotorIndisponivel::class);

        $this->motor->situacao();
    }

    public function testServicoForaDoArViraMotorIndisponivel(): void
    {
        $this->cliente->falhar();

        $this->expectException(MotorIndisponivel::class);

        $this->motor->identificar(self::JPEG);
    }

    public function testSubstituirIndiceEnviaOsVetoresEmBase64ComTempoProprio(): void
    {
        $this->cliente->responder(200, ['vetores' => 1, 'pessoas' => 1, 'assinatura' => 'x']);

        $situacao = $this->motor->substituirIndice([
            ['foto_id' => 5, 'pessoa_id' => 2, 'modelo' => 'SFace 2021dec', 'vetor' => 'bytes'],
        ]);

        $enviado = json_decode((string) $this->cliente->curl_options[CURLOPT_POSTFIELDS], true);

        $this->assertSame(['vetores' => 1, 'pessoas' => 1, 'assinatura' => 'x'], $situacao);
        $this->assertSame(base64_encode('bytes'), $enviado['vetores'][0]['vetor']);
        $this->assertSame(10000.0, (float) $this->cliente->curl_options[CURLOPT_TIMEOUT_MS]);
    }

    public function testRemoverDoIndiceDevolveQuantosSairam(): void
    {
        $this->cliente->responder(200, ['removidos' => 3, 'vetores' => 0, 'pessoas' => 0, 'assinatura' => 'y']);

        $resultado = $this->motor->removerDoIndice(4);

        $this->assertSame(3, $resultado['removidos']);
        $this->assertSame(
            ['pessoa_id' => 4, 'fotos' => []],
            json_decode((string) $this->cliente->curl_options[CURLOPT_POSTFIELDS], true),
        );
    }
}

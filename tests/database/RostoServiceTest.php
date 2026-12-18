<?php

declare(strict_types=1);

namespace Tests\Database;

use App\Libraries\CofreFotos;
use App\Models\FotoFacialModel;
use App\Models\PessoaModel;
use App\Services\RostoService;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\CadastroRosto;
use Config\Database;
use Config\Fotos;
use Tests\Support\MotorFalso;

/**
 * Regras do cadastro de rosto: qualidade, limites, permissão, gravação e auditoria.
 *
 * @internal
 */
final class RostoServiceTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $refresh   = true;
    protected $namespace = null;

    private Fotos $fotos;
    private MotorFalso $motor;
    private CadastroRosto $regras;
    private RostoService $rostos;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fotos        = new Fotos();
        $this->fotos->chave = str_repeat('ef', 32);
        $this->fotos->pasta = WRITEPATH . 'fotos-de-teste-' . bin2hex(random_bytes(4));
        $this->motor        = new MotorFalso();
        $this->regras       = new CadastroRosto();
        $this->rostos       = new RostoService(
            service('auditoria'),
            Database::connect($this->DBGroup),
            new CofreFotos($this->fotos),
            $this->motor,
            $this->regras,
        );
    }

    protected function tearDown(): void
    {
        foreach (glob($this->fotos->pasta . '/*') ?: [] as $arquivo) {
            unlink($arquivo);
        }

        if (is_dir($this->fotos->pasta)) {
            rmdir($this->fotos->pasta);
        }

        parent::tearDown();
    }

    public function testCadastraAsTresFotosCriptografadasAuditadasENoIndice(): void
    {
        $operador = $this->conta('administrador');
        $pessoaId = $this->pessoa();

        $resultado = $this->rostos->cadastrar($operador, $pessoaId, $this->imagens(3), 'webcam');

        $this->assertTrue($resultado['sucesso'], $resultado['mensagem']);
        $this->assertCount(3, $resultado['fotos']);
        $this->assertSame(3, $this->rostos->contarFotos($pessoaId));

        foreach (model(FotoFacialModel::class, false)->where('pessoa_id', $pessoaId)->findAll() as $foto) {
            $gravado = (string) file_get_contents($this->fotos->pasta . '/' . $foto['arquivo']);

            $this->assertStringStartsWith('RFF1', $gravado);
            $this->assertSame(512, strlen($foto['vetor']));
            $this->assertSame('webcam', $foto['origem']);
            $this->assertSame((int) $operador->id, (int) $foto['created_by']);
            $this->seeInDatabase('eventos_auditoria', [
                'modulo'        => 'faces',
                'acao'          => 'cadastrar',
                'entidade_tipo' => 'foto_facial',
                'entidade_id'   => $foto['id'],
                'descricao'     => 'Foto de rosto cadastrada (webcam).',
            ]);
        }

        $this->assertSame($resultado['fotos'], array_keys($this->motor->indice));
    }

    public function testUmaFotoRuimRecusaOCadastroInteiroSemGravarNada(): void
    {
        $pessoaId              = $this->pessoa();
        $this->motor->analises = [[], ['rostos' => 2]];

        $resultado = $this->rostos->cadastrar($this->conta('administrador'), $pessoaId, $this->imagens(3), 'webcam');

        $this->assertFalse($resultado['sucesso']);
        $this->assertSame('FOTO_RECUSADA', $resultado['codigo']);
        $this->assertStringStartsWith('Foto 2: Há mais de um rosto', $resultado['mensagem']);
        $this->assertSame(0, $this->rostos->contarFotos($pessoaId));
        $this->assertSame([], glob($this->fotos->pasta . '/*.foto') ?: []);
        $this->dontSeeInDatabase('eventos_auditoria', ['modulo' => 'faces']);
    }

    public function testImagemQueNaoEFotoERecusadaAntesDoMotor(): void
    {
        $imagens    = $this->imagens(3);
        $imagens[0] = 'não é imagem';

        $resultado = $this->rostos->cadastrar($this->conta('administrador'), $this->pessoa(), $imagens, 'webcam');

        $this->assertSame('FORMATO_INVALIDO', $resultado['codigo']);
        $this->assertNotContains('analisar', $this->motor->chamadas);
    }

    public function testRecusaSemPermissaoPessoaInativaQuantidadeErradaELimite(): void
    {
        $pessoaId = $this->pessoa();

        $this->assertSame(
            'SEM_PERMISSAO',
            $this->rostos->cadastrar($this->conta('usuario'), $pessoaId, $this->imagens(3), 'webcam')['codigo'],
        );

        $administrador = $this->conta('administrador', 'chefe');

        $this->assertSame(
            'PESSOA_INATIVA',
            $this->rostos->cadastrar($administrador, $this->pessoa('inativa'), $this->imagens(3), 'webcam')['codigo'],
        );
        $this->assertSame(
            'FOTOS_INCOMPLETAS',
            $this->rostos->cadastrar($administrador, $pessoaId, $this->imagens(2), 'webcam')['codigo'],
        );
        $this->assertSame(
            'FOTOS_INCOMPLETAS',
            $this->rostos->cadastrar($administrador, $pessoaId, $this->imagens(3), 'scanner')['codigo'],
        );

        $this->regras->maximoFotosPorPessoa = 5;
        $this->rostos->cadastrar($administrador, $pessoaId, $this->imagens(3), 'webcam');

        $this->assertSame(
            'LIMITE_DE_FOTOS',
            $this->rostos->cadastrar($administrador, $pessoaId, $this->imagens(3), 'webcam')['codigo'],
        );
    }

    public function testCadastroValeMesmoComOIndiceForaDoAr(): void
    {
        $this->motor->indiceForaDoAr = true;
        $pessoaId                    = $this->pessoa();

        $resultado = $this->rostos->cadastrar($this->conta('administrador'), $pessoaId, $this->imagens(3), 'celular');

        $this->assertTrue($resultado['sucesso']);
        $this->assertSame(3, $this->rostos->contarFotos($pessoaId));
    }

    public function testMotorForaDoArNaAvaliacaoDevolveMensagemClara(): void
    {
        $this->motor->foraDoAr = true;

        $avaliacao = $this->rostos->avaliar($this->imagens(1)[0]);

        $this->assertFalse($avaliacao['sucesso']);
        $this->assertSame('SERVICO_INDISPONIVEL', $avaliacao['codigo']);
    }

    public function testAvaliarAceitaFotoBoaERecusaComOMotivo(): void
    {
        $this->assertTrue($this->rostos->avaliar($this->imagens(1)[0])['aceita']);

        $this->motor->analises = [['rostos' => 0, 'vetor' => null]];
        $recusada              = $this->rostos->avaliar($this->imagens(1)[0]);

        $this->assertFalse($recusada['aceita']);
        $this->assertSame('Nenhum rosto encontrado na foto.', $recusada['mensagem']);
    }

    public function testMotivosDeRecusaPorQualidade(): void
    {
        $boa     = MotorFalso::analiseBoa();
        $ruim    = $boa;
        $ruim['qualidade'] = [
            'tamanho_rosto'     => 50,
            'nitidez'           => 10.0,
            'rotacao_graus'     => -25.0,
            'desvio_horizontal' => 0.4,
            'desvio_vertical'   => 0.5,
        ];
        $ruim['rosto']['confianca'] = 0.5;

        $this->assertSame([], $this->rostos->motivosDeRecusa($boa));
        $this->assertSame([
            'O rosto não aparece com clareza.',
            'O rosto está pequeno. Aproxime-se da câmera.',
            'A foto está borrada. Fique parado e com boa luz.',
            'A cabeça está inclinada. Deixe os olhos na horizontal.',
            'Olhe de frente para a câmera.',
        ], $this->rostos->motivosDeRecusa($ruim));
    }

    /**
     * @return list<string>
     */
    private function imagens(int $quantidade): array
    {
        $imagens = [];

        for ($i = 0; $i < $quantidade; $i++) {
            $imagem = imagecreatetruecolor(400, 400);
            imagefilledellipse($imagem, 200, 200, 180 + $i, 240, 0xC08060);
            ob_start();
            imagejpeg($imagem);
            $imagens[] = (string) ob_get_clean();
        }

        return $imagens;
    }

    private function pessoa(string $situacao = 'ativa'): int
    {
        return (int) model(PessoaModel::class, false)->insert([
            'tipo'      => 'aluno',
            'nome'      => 'Pessoa de Teste',
            'matricula' => 'T' . bin2hex(random_bytes(5)),
            'situacao'  => $situacao,
        ]);
    }

    private function conta(string $grupo, string $nome = ''): User
    {
        $nome     = $nome !== '' ? $nome : 'membro_' . $grupo;
        $usuarios = model(UserModel::class, false);
        $usuarios->save(new User([
            'username' => $nome,
            'email'    => $nome . '@example.com',
            'password' => 'Senha-de-teste-bem-longa-42',
            'active'   => true,
        ]));
        $conta = $usuarios->findById($usuarios->getInsertID());
        $conta->addGroup($grupo);

        return $conta;
    }
}

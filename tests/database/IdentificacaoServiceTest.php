<?php

declare(strict_types=1);

namespace Tests\Database;

use App\Libraries\CofreFotos;
use App\Models\PessoaModel;
use App\Services\IdentificacaoService;
use App\Services\IndiceFacialService;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\Database;
use Config\Fotos;
use Config\Reconhecimento;
use Tests\Support\MotorFalso;

/**
 * Identificação no laboratório: permissão, registro da tentativa, auditoria e regra ajustável.
 *
 * @internal
 */
final class IdentificacaoServiceTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $refresh   = true;
    protected $namespace = null;

    private MotorFalso $motor;
    private IdentificacaoService $identificacao;

    protected function setUp(): void
    {
        parent::setUp();

        cache()->delete(IndiceFacialService::CHAVE_CONFERENCIA);

        $fotos               = new Fotos();
        $fotos->chave        = str_repeat('ef', 32);
        $this->motor         = new MotorFalso();
        $banco               = Database::connect($this->DBGroup);
        $this->identificacao = new IdentificacaoService(
            service('auditoria'),
            $banco,
            new CofreFotos($fotos),
            $this->motor,
            new IndiceFacialService($this->motor, $banco),
            new Reconhecimento(),
        );
    }

    protected function tearDown(): void
    {
        cache()->delete(IndiceFacialService::CHAVE_CONFERENCIA);

        parent::tearDown();
    }

    public function testReconheceRegistraAuditaEMostraOsNomes(): void
    {
        $operador = $this->conta('administrador');
        $maria    = $this->pessoa('Maria de Teste');
        $joao     = $this->pessoa('João de Teste');
        $this->motor->identificacoes[] = ['candidatos' => [
            ['pessoa_id' => $maria, 'foto_id' => 1, 'similaridade' => 0.71],
            ['pessoa_id' => $joao, 'foto_id' => 2, 'similaridade' => 0.22],
        ]];

        $resultado = $this->identificacao->identificarNoLaboratorio($operador, $this->imagem(), null, null, 12.5);

        $this->assertTrue($resultado['sucesso'], $resultado['mensagem']);
        $this->assertSame('reconhecido', $resultado['decisao']);
        $this->assertSame($maria, $resultado['pessoaId']);
        $this->assertSame(['Maria de Teste', 'João de Teste'], array_column($resultado['candidatos'], 'nome'));
        $this->assertSame(12.5, $resultado['tempos']['navegador']);
        $this->assertArrayHasKey('php', $resultado['tempos']);
        $this->seeInDatabase('identificacoes', [
            'id'                 => $resultado['identificacaoId'],
            'usuario_id'         => $operador->id,
            'origem'             => 'laboratorio',
            'pessoa_sugerida_id' => $maria,
            'decisao'            => 'reconhecido',
            'similaridade'       => '0.7100',
            'similaridade_segunda' => '0.2200',
            'limiar'             => '0.5000',
            'margem'             => '0.0500',
        ]);
        $this->seeInDatabase('eventos_auditoria', [
            'modulo'        => 'faces',
            'acao'          => 'identificar',
            'entidade_tipo' => 'identificacao',
            'entidade_id'   => $resultado['identificacaoId'],
            'resultado'     => 'concluida',
        ]);
    }

    public function testUsaOLimiarEAMargemAjustadosNaTela(): void
    {
        $operador = $this->conta('administrador');
        $maria    = $this->pessoa('Maria de Teste');
        $this->motor->identificacoes[] = [
            'candidatos' => [['pessoa_id' => $maria, 'foto_id' => 1, 'similaridade' => 0.5]],
        ];

        $resultado = $this->identificacao->identificarNoLaboratorio($operador, $this->imagem(), 0.6, 0.1);

        $this->assertSame('desconhecido', $resultado['decisao']);
        $this->assertNull($resultado['pessoaId']);
        // A pessoa mais parecida fica gravada mesmo sem ser aceita: a calibragem precisa dela.
        $this->seeInDatabase('identificacoes', [
            'id'                 => $resultado['identificacaoId'],
            'pessoa_sugerida_id' => $maria,
            'similaridade'       => '0.5000',
            'limiar'             => '0.6000',
            'margem'             => '0.1000',
            'decisao'            => 'desconhecido',
        ]);
    }

    public function testNaoGuardaAImagemDaTentativa(): void
    {
        $operador = $this->conta('administrador');
        $antes    = glob(WRITEPATH . 'fotos/*.foto') ?: [];

        $this->identificacao->identificarNoLaboratorio($operador, $this->imagem());

        $this->assertSame($antes, glob(WRITEPATH . 'fotos/*.foto') ?: []);
        $this->dontSeeInDatabase('fotos_faciais', ['id >' => 0]);
    }

    public function testRecusaQuemNaoTemPermissao(): void
    {
        $resultado = $this->identificacao->identificarNoLaboratorio($this->conta('sistema'), $this->imagem());

        $this->assertSame('SEM_PERMISSAO', $resultado['codigo']);
        $this->assertSame([], $this->motor->chamadas);
        $this->dontSeeInDatabase('identificacoes', ['id >' => 0]);
    }

    public function testRecusaArquivoQueNaoEImagem(): void
    {
        $resultado = $this->identificacao->identificarNoLaboratorio($this->conta('administrador'), 'nao e imagem');

        $this->assertFalse($resultado['sucesso']);
        $this->assertSame('validacao', $resultado['tipo']);
        $this->dontSeeInDatabase('identificacoes', ['id >' => 0]);
    }

    public function testAvisaQuandoOServicoEstaForaDoAr(): void
    {
        $this->motor->foraDoAr = true;

        $resultado = $this->identificacao->identificarNoLaboratorio($this->conta('administrador'), $this->imagem());

        $this->assertSame('SERVICO_INDISPONIVEL', $resultado['codigo']);
        $this->dontSeeInDatabase('identificacoes', ['id >' => 0]);
    }

    public function testConfereOIndiceUmaVezPorIntervalo(): void
    {
        $operador = $this->conta('administrador');

        $this->identificacao->identificarNoLaboratorio($operador, $this->imagem());
        $this->identificacao->identificarNoLaboratorio($operador, $this->imagem());

        $this->assertSame(['situacao', 'identificar', 'identificar'], $this->motor->chamadas);
    }

    private function imagem(): string
    {
        $imagem = imagecreatetruecolor(400, 400);
        imagefilledellipse($imagem, 200, 200, 180, 240, 0xC08060);
        ob_start();
        imagejpeg($imagem);

        return (string) ob_get_clean();
    }

    private function pessoa(string $nome): int
    {
        return (int) model(PessoaModel::class, false)->insert([
            'tipo'      => 'aluno',
            'nome'      => $nome,
            'matricula' => 'T' . bin2hex(random_bytes(5)),
            'situacao'  => 'ativa',
        ]);
    }

    private function conta(string $grupo): User
    {
        $usuarios = model(UserModel::class, false);
        $usuarios->save(new User([
            'username' => 'membro_' . $grupo,
            'email'    => 'membro_' . $grupo . '@example.com',
            'password' => 'Senha-de-teste-bem-longa-42',
            'active'   => true,
        ]));
        $conta = $usuarios->findById($usuarios->getInsertID());
        $conta->addGroup($grupo);

        return $conta;
    }
}

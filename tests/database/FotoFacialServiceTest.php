<?php

declare(strict_types=1);

namespace Tests\Database;

use App\Libraries\CofreFotos;
use App\Models\FotoFacialModel;
use App\Models\PessoaModel;
use App\Services\AuditoriaService;
use App\Services\FotoFacialService;
use App\Services\IndiceFacialService;
use App\Services\RostoService;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\Auditoria;
use Config\CadastroRosto;
use Config\Database;
use Config\Fotos;
use Tests\Support\MotorFalso;

/**
 * Consulta e exclusão de fotos de rosto e de pessoa: apaga de fato, audita e tira do índice.
 *
 * @internal
 */
final class FotoFacialServiceTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $refresh   = true;
    protected $namespace = null;

    private Fotos $configuracao;
    private MotorFalso $motor;
    private FotoFacialService $fotos;
    private RostoService $rostos;
    private User $administrador;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configuracao        = new Fotos();
        $this->configuracao->chave = str_repeat('ef', 32);
        $this->configuracao->pasta = WRITEPATH . 'fotos-de-teste-' . bin2hex(random_bytes(4));
        $this->motor               = new MotorFalso();
        $banco                     = Database::connect($this->DBGroup);
        $cofre                     = new CofreFotos($this->configuracao);
        $this->fotos               = new FotoFacialService(service('auditoria'), $banco, $cofre, $this->motor);
        $this->rostos              = new RostoService(
            service('auditoria'),
            $banco,
            $cofre,
            $this->motor,
            new CadastroRosto(),
        );
        $this->administrador       = $this->conta('administrador');
    }

    protected function tearDown(): void
    {
        foreach (glob($this->configuracao->pasta . '/*') ?: [] as $arquivo) {
            unlink($arquivo);
        }

        if (is_dir($this->configuracao->pasta)) {
            rmdir($this->configuracao->pasta);
        }

        cache()->delete(IndiceFacialService::CHAVE_CONFERENCIA);

        parent::tearDown();
    }

    public function testListaAsFotosSemArquivoNemVetor(): void
    {
        $pessoaId = $this->pessoaComFotos();

        $lista = $this->fotos->listarFotos($pessoaId);

        $this->assertCount(3, $lista);
        $this->assertArrayNotHasKey('vetor', $lista[0]);
        $this->assertArrayNotHasKey('arquivo', $lista[0]);
        $this->assertSame('webcam', $lista[0]['origem']);
        $this->assertArrayHasKey('nitidez', $lista[0]['qualidade']);
    }

    public function testVerUmaFotoDecifraEAudita(): void
    {
        $pessoaId = $this->pessoaComFotos();
        $fotoId   = $this->fotos->listarFotos($pessoaId)[0]['id'];

        $resultado = $this->fotos->lerFoto($this->administrador, $pessoaId, $fotoId);

        $this->assertTrue($resultado['sucesso']);
        $this->assertStringStartsWith("\xFF\xD8", $resultado['imagem'] ?? '');
        $this->seeInDatabase('eventos_auditoria', [
            'acao'          => 'visualizar',
            'entidade_tipo' => 'foto_facial',
            'entidade_id'   => $fotoId,
        ]);
    }

    public function testNaoMostraFotoDeOutraPessoa(): void
    {
        $fotoId = $this->fotos->listarFotos($this->pessoaComFotos())[0]['id'];

        $resultado = $this->fotos->lerFoto($this->administrador, $this->pessoa(), $fotoId);

        $this->assertSame('FOTO_NAO_ENCONTRADA', $resultado['codigo']);
        $this->dontSeeInDatabase('eventos_auditoria', ['acao' => 'visualizar']);
    }

    public function testExcluiUmaFotoDeFato(): void
    {
        $pessoaId = $this->pessoaComFotos();
        $foto     = model(FotoFacialModel::class, false)->where('pessoa_id', $pessoaId)->first();

        $resultado = $this->fotos->excluirFotos($this->administrador, $pessoaId, (int) $foto['id']);

        $this->assertTrue($resultado['sucesso'], $resultado['mensagem']);
        $this->assertFileDoesNotExist($this->configuracao->pasta . '/' . $foto['arquivo']);
        $this->dontSeeInDatabase('fotos_faciais', ['id' => $foto['id']]);
        $this->assertSame(2, $this->rostos->contarFotos($pessoaId));
        $this->assertArrayNotHasKey((int) $foto['id'], $this->motor->indice);
        $this->assertCount(2, $this->motor->indice);
        $this->seeInDatabase('eventos_auditoria', [
            'modulo'        => 'faces',
            'acao'          => 'excluir',
            'entidade_tipo' => 'foto_facial',
            'entidade_id'   => $foto['id'],
            'usuario_id'    => $this->administrador->id,
        ]);
    }

    public function testExcluiTodasAsFotosDaPessoa(): void
    {
        $pessoaId = $this->pessoaComFotos();
        $outra    = $this->pessoaComFotos();

        $resultado = $this->fotos->excluirFotos($this->administrador, $pessoaId);

        $this->assertSame('3 fotos de rosto excluídas.', $resultado['mensagem']);
        $this->assertSame(0, $this->rostos->contarFotos($pessoaId));
        $this->assertSame(3, $this->rostos->contarFotos($outra));
        $this->assertCount(3, $this->motor->indice);
        $this->assertCount(3, glob($this->configuracao->pasta . '/*.foto') ?: []);
    }

    public function testExcluiAPessoaComAsFotos(): void
    {
        $pessoaId = $this->pessoaComFotos();

        $resultado = $this->fotos->excluirPessoa($this->administrador, $pessoaId);

        $this->assertTrue($resultado['sucesso'], $resultado['mensagem']);
        $this->assertNull(model(PessoaModel::class, false)->find($pessoaId));
        $this->dontSeeInDatabase('fotos_faciais', ['pessoa_id' => $pessoaId]);
        $this->assertSame([], glob($this->configuracao->pasta . '/*.foto') ?: []);
        $this->assertSame([], $this->motor->indice);
        $this->seeInDatabase('eventos_auditoria', [
            'modulo'        => 'pessoas',
            'acao'          => 'excluir',
            'entidade_tipo' => 'pessoa',
            'entidade_id'   => $pessoaId,
        ]);
        $this->assertSame(3, $this->contarEventos('foto_facial', 'excluir'));
    }

    public function testSemPermissaoNaoExcluiNada(): void
    {
        $pessoaId   = $this->pessoaComFotos();
        $cadastrador = $this->conta('cadastrador', 'cadastrador');

        $this->assertSame('SEM_PERMISSAO', $this->fotos->excluirFotos($cadastrador, $pessoaId)['codigo']);
        $this->assertSame('SEM_PERMISSAO', $this->fotos->excluirPessoa($cadastrador, $pessoaId)['codigo']);
        $this->assertSame('SEM_PERMISSAO', $this->fotos->lerFoto($cadastrador, $pessoaId, 1)['codigo']);
        $this->assertSame(3, $this->rostos->contarFotos($pessoaId));
        $this->assertCount(3, $this->motor->indice);
    }

    public function testFalhaNoMeioDesfazTudoEMantemOsArquivos(): void
    {
        $pessoaId = $this->pessoaComFotos();
        $banco    = Database::connect($this->DBGroup);
        $semChave = new Auditoria();
        // A config lê a chave do .env ao ser criada; uma chave inválida faz a auditoria recusar.
        $semChave->chave = 'invalida';
        $quebrado = new FotoFacialService(
            new AuditoriaService(null, null, $banco, $semChave),
            $banco,
            new CofreFotos($this->configuracao),
            $this->motor,
        );

        $resultado = $quebrado->excluirFotos($this->administrador, $pessoaId);

        $this->assertSame('ERRO_INESPERADO', $resultado['codigo']);
        $this->assertSame(3, $this->rostos->contarFotos($pessoaId));
        $this->assertCount(3, glob($this->configuracao->pasta . '/*.foto') ?: []);
        $this->assertSame(0, $this->contarEventos('foto_facial', 'excluir'));
        $this->assertCount(3, $this->motor->indice);
    }

    public function testIndiceForaDoArNaoImpedeAExclusaoEPedeConferencia(): void
    {
        $pessoaId = $this->pessoaComFotos();
        cache()->save(IndiceFacialService::CHAVE_CONFERENCIA, time(), 60);
        $this->motor->foraDoAr = true;

        $resultado = $this->fotos->excluirFotos($this->administrador, $pessoaId);

        $this->assertTrue($resultado['sucesso']);
        $this->dontSeeInDatabase('fotos_faciais', ['pessoa_id' => $pessoaId]);
        $this->assertNull(cache()->get(IndiceFacialService::CHAVE_CONFERENCIA));
    }

    private function contarEventos(string $entidade, string $acao): int
    {
        return Database::connect($this->DBGroup)->table('eventos_auditoria')
            ->where(['entidade_tipo' => $entidade, 'acao' => $acao])
            ->countAllResults();
    }

    private function pessoaComFotos(): int
    {
        $pessoaId  = $this->pessoa();
        $resultado = $this->rostos->cadastrar($this->administrador, $pessoaId, $this->imagens(), 'webcam');
        $this->assertTrue($resultado['sucesso'], $resultado['mensagem']);

        return $pessoaId;
    }

    /**
     * @return list<string>
     */
    private function imagens(): array
    {
        $imagens = [];

        for ($i = 0; $i < 3; $i++) {
            $imagem = imagecreatetruecolor(400, 400);
            imagefilledellipse($imagem, 200, 200, 180 + $i, 240, 0xC08060);
            ob_start();
            imagejpeg($imagem);
            $imagens[] = (string) ob_get_clean();
        }

        return $imagens;
    }

    private function pessoa(): int
    {
        return (int) model(PessoaModel::class, false)->insert([
            'tipo'      => 'aluno',
            'nome'      => 'Pessoa de Teste',
            'matricula' => 'T' . bin2hex(random_bytes(5)),
            'situacao'  => 'ativa',
        ]);
    }

    private function conta(string $grupo, string $nome = 'administrador'): User
    {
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

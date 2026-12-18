<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Libraries\CofreFotos;
use App\Models\FotoFacialModel;
use App\Models\PessoaModel;
use App\Services\FotoFacialService;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;
use Config\Fotos;
use Config\Services;
use Tests\Support\MotorFalso;

/**
 * Rotas das fotos de rosto (faces.consultar, faces.excluir) e da exclusão de pessoa.
 *
 * @internal
 */
final class FotosTest extends CIUnitTestCase
{
    use AuthenticationTesting;
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $refresh   = true;
    protected $namespace = null;

    private Fotos $configuracao;
    private CofreFotos $cofre;
    private int $pessoaId;
    private int $fotoId;

    protected function setUp(): void
    {
        parent::setUp();

        Services::resetSingle('auth');
        Services::resetSingle('pager');

        $this->configuracao        = new Fotos();
        $this->configuracao->chave = str_repeat('ab', 32);
        $this->configuracao->pasta = WRITEPATH . 'fotos-de-teste-' . bin2hex(random_bytes(4));
        $this->cofre               = new CofreFotos($this->configuracao);

        Services::injectMock('fotosFaciais', new FotoFacialService(
            service('auditoria'),
            Database::connect($this->DBGroup),
            $this->cofre,
            new MotorFalso(),
        ));

        $this->pessoaId = (int) model(PessoaModel::class, false)->insert([
            'tipo'      => 'aluno',
            'nome'      => 'Lia Moraes',
            'matricula' => '2024LM01',
            'situacao'  => 'ativa',
        ]);
        $this->fotoId = $this->guardarFoto();
    }

    protected function tearDown(): void
    {
        foreach (glob($this->configuracao->pasta . '/*') ?: [] as $arquivo) {
            unlink($arquivo);
        }

        if (is_dir($this->configuracao->pasta)) {
            rmdir($this->configuracao->pasta);
        }

        Services::resetSingle('fotosFaciais');

        parent::tearDown();
    }

    public function testPaginaMostraAsFotosEOsBotoesDeExcluir(): void
    {
        $pagina = $this->actingAs($this->conta('administrador'))->get("pessoas/{$this->pessoaId}/fotos");

        $pagina->assertOK();
        $pagina->assertSee('Lia Moraes');
        $pagina->assertSee("pessoas/{$this->pessoaId}/fotos/{$this->fotoId}");
        $pagina->assertSee('Excluir todas');
    }

    public function testListaDePessoasLevaAsFotos(): void
    {
        $lista = $this->actingAs($this->conta('administrador'))->get('pessoas');

        $lista->assertSee("pessoas/{$this->pessoaId}/fotos");
    }

    public function testImagemSaiSemCacheEFicaNaAuditoria(): void
    {
        $resposta = $this->actingAs($this->conta('administrador'))
            ->get("pessoas/{$this->pessoaId}/fotos/{$this->fotoId}");

        $resposta->assertOK();
        $this->assertStringStartsWith('image/jpeg', $resposta->response()->getHeaderLine('Content-Type'));
        $this->assertStringContainsString('no-store', $resposta->response()->getHeaderLine('Cache-Control'));
        $this->assertStringStartsWith("\xFF\xD8", (string) $resposta->response()->getBody());
        $this->seeInDatabase('eventos_auditoria', ['acao' => 'visualizar', 'entidade_id' => $this->fotoId]);
    }

    public function testCadastradorNaoVeNemExclui(): void
    {
        $cadastrador = $this->conta('cadastrador');

        $this->actingAs($cadastrador)->get("pessoas/{$this->pessoaId}/fotos")->assertRedirect();
        $this->actingAs($cadastrador)->get("pessoas/{$this->pessoaId}/fotos/{$this->fotoId}")->assertRedirect();
        $this->actingAs($cadastrador)->post("pessoas/{$this->pessoaId}/fotos/excluir", $this->csrf())->assertRedirect();
        $this->actingAs($cadastrador)->post("pessoas/{$this->pessoaId}/excluir", $this->csrf())->assertRedirect();

        $this->seeInDatabase('fotos_faciais', ['id' => $this->fotoId]);
        $this->assertNotNull(model(PessoaModel::class, false)->find($this->pessoaId));
    }

    public function testExcluiUmaFotoPelaTela(): void
    {
        $resposta = $this->actingAs($this->conta('administrador'))
            ->post("pessoas/{$this->pessoaId}/fotos/{$this->fotoId}/excluir", $this->csrf());

        $resposta->assertRedirectTo(url_to('fotos.index', $this->pessoaId));
        $resposta->assertSessionHas('success', 'Foto de rosto excluída.');
        $this->dontSeeInDatabase('fotos_faciais', ['id' => $this->fotoId]);
    }

    public function testEdicaoOfereceExcluirEAExclusaoTiraAPessoaDasListas(): void
    {
        $administrador = $this->conta('administrador');

        $this->actingAs($administrador)->get("pessoas/{$this->pessoaId}/editar")->assertSee('Excluir pessoa');

        $resposta = $this->actingAs($administrador)->post("pessoas/{$this->pessoaId}/excluir", $this->csrf());

        $resposta->assertRedirectTo(url_to('pessoas.index'));
        $this->assertNull(model(PessoaModel::class, false)->find($this->pessoaId));
        $this->dontSeeInDatabase('fotos_faciais', ['pessoa_id' => $this->pessoaId]);
        $this->assertSame([], glob($this->configuracao->pasta . '/*.foto') ?: []);
    }

    private function guardarFoto(): int
    {
        $imagem = imagecreatetruecolor(300, 400);
        ob_start();
        imagejpeg($imagem);
        $jpeg = (string) ob_get_clean();

        return (int) model(FotoFacialModel::class, false)->insert([
            'pessoa_id'   => $this->pessoaId,
            'arquivo'     => $this->cofre->guardar($jpeg),
            'hash_sha256' => hash('sha256', $jpeg),
            'origem'      => 'webcam',
            'qualidade'   => json_encode(['nitidez' => 120.0]),
            'modelo'      => 'SFace 2021dec',
            'vetor'       => random_bytes(512),
            'ativa'       => 1,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function csrf(): array
    {
        return [csrf_token() => csrf_hash()];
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

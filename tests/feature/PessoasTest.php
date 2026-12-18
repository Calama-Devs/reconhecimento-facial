<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\PessoaModel;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Services;

/**
 * Tela de pessoas: lista com pessoas.consultar, cadastro e edição com pessoas.editar.
 *
 * @internal
 */
final class PessoasTest extends CIUnitTestCase
{
    use AuthenticationTesting;
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $refresh   = true;
    protected $namespace = null;

    protected function setUp(): void
    {
        parent::setUp();

        Services::resetSingle('auth');
        Services::resetSingle('pager');
    }

    public function testListaFiltraPorPesquisaETipo(): void
    {
        $this->pessoa('aluno', 'Ana Beatriz Souza', '2024ABC01');
        $this->pessoa('servidor', 'Bruno Lima', null, '1234567');

        $recepcao = $this->conta('porteiro', 'recepcao');

        $lista = $this->actingAs($recepcao)->get('pessoas');
        $lista->assertSee('Ana Beatriz Souza');
        $lista->assertSee('Bruno Lima');

        $resposta = $this->actingAs($recepcao)->get('pessoas?pesquisa=2024abc&tipo=aluno');
        $resposta->assertSee('Ana Beatriz Souza');
        $resposta->assertDontSee('Bruno Lima');
        $resposta->assertDontSee('Nova pessoa');
    }

    public function testCuringaNaPesquisaETratadoComoTexto(): void
    {
        $this->pessoa('aluno', 'Carla Dias', '2024CD01');

        $this->actingAs($this->conta('porteiro', 'recepcao'))->get('pessoas?pesquisa=%25')
            ->assertSee('Nenhuma pessoa encontrada.');
    }

    public function testSemPermissaoDeEditarNaoCadastra(): void
    {
        $recepcao = $this->conta('porteiro', 'recepcao');

        $this->actingAs($recepcao)->get('pessoas/nova')->assertRedirect();
        $this->actingAs($recepcao)
            ->post('pessoas', $this->formulario('aluno', 'Davi Melo', '2024DM01'))
            ->assertRedirect();

        $this->dontSeeInDatabase('pessoas', ['nome' => 'Davi Melo']);
    }

    public function testCadastraAlunoEAudita(): void
    {
        $administrador = $this->conta('chefe', 'administrador');

        $resposta = $this->actingAs($administrador)
            ->post('pessoas', $this->formulario('aluno', '  Érica   D\'Ávila  ', ' 2024ed01 ', '999'));

        $resposta->assertRedirectTo(url_to('pessoas.index'));
        $this->seeInDatabase('pessoas', [
            'nome'       => "Érica D'Ávila",
            'matricula'  => '2024ED01',
            'siape'      => null,
            'situacao'   => 'ativa',
            'created_by' => $administrador->id,
        ]);
        $this->seeInDatabase('eventos_auditoria', [
            'modulo'     => 'pessoas',
            'acao'       => 'criar',
            'usuario_id' => $administrador->id,
            'descricao'  => 'Pessoa cadastrada (aluno).',
        ]);
    }

    public function testMatriculaRepetidaERecusada(): void
    {
        $this->pessoa('aluno', 'Fábio Reis', '2024FR01');

        $resposta = $this->actingAs($this->conta('chefe', 'administrador'))
            ->post('pessoas', $this->formulario('aluno', 'Outra Pessoa', '2024fr01'));

        $resposta->assertRedirectTo(url_to('pessoas.nova'));
        $resposta->assertSessionHas('errors', ['matricula' => 'Já existe uma pessoa com esta matrícula.']);
        $this->dontSeeInDatabase('pessoas', ['nome' => 'Outra Pessoa']);
    }

    public function testServidorPrecisaDeSiape(): void
    {
        $resposta = $this->actingAs($this->conta('chefe', 'administrador'))
            ->post('pessoas', $this->formulario('servidor', 'Gabriel Nunes', '2024GN01'));

        $resposta->assertSessionHas('errors', ['siape' => 'Informe o SIAPE.']);
        $this->dontSeeInDatabase('pessoas', ['nome' => 'Gabriel Nunes']);
    }

    public function testVisitanteAindaNaoECadastradoPeloFormulario(): void
    {
        $resposta = $this->actingAs($this->conta('chefe', 'administrador'))
            ->post('pessoas', $this->formulario('visitante', 'Helena Prado'));

        $resposta->assertSessionHas('errors', ['tipo' => 'Escolha aluno ou servidor.']);
    }

    public function testEditaEAuditaSoOsCamposAlterados(): void
    {
        $administrador = $this->conta('chefe', 'administrador');
        $pessoaId      = $this->pessoa('aluno', 'Igor Matos', '2024IM01');

        $this->actingAs($administrador)->get("pessoas/{$pessoaId}/editar")->assertSee('Igor Matos');

        $resposta = $this->actingAs($administrador)->post("pessoas/{$pessoaId}", $this->formulario(
            'aluno',
            'Igor Matos Filho',
            '2024IM01',
            '',
            'inativa',
        ));

        $resposta->assertRedirectTo(url_to('pessoas.editar', $pessoaId));
        $this->seeInDatabase('pessoas', ['id' => $pessoaId, 'nome' => 'Igor Matos Filho', 'situacao' => 'inativa']);
        $this->seeInDatabase('eventos_auditoria', [
            'acao'        => 'alterar',
            'entidade_id' => $pessoaId,
            'descricao'   => 'Dados da pessoa alterados: nome, situação.',
        ]);
    }

    public function testEditarMantendoAPropriaMatriculaPassaNaRegraDeUnicidade(): void
    {
        $administrador = $this->conta('chefe', 'administrador');
        $pessoaId      = $this->pessoa('aluno', 'Júlia Castro', '2024JC01');

        $this->actingAs($administrador)
            ->post("pessoas/{$pessoaId}", $this->formulario('aluno', 'Júlia Castro', '2024JC01', '', 'ativa'))
            ->assertSessionHas('success', 'Nada foi alterado.');
    }

    public function testPessoaInexistenteDa404(): void
    {
        $this->expectException(\CodeIgniter\Exceptions\PageNotFoundException::class);

        $this->actingAs($this->conta('chefe', 'administrador'))->get('pessoas/999/editar');
    }

    /**
     * @return array<string, string>
     */
    private function formulario(
        string $tipo,
        string $nome,
        string $matricula = '',
        string $siape = '',
        string $situacao = '',
    ): array {
        return [
            csrf_token() => csrf_hash(),
            'tipo'       => $tipo,
            'nome'       => $nome,
            'matricula'  => $matricula,
            'siape'      => $siape,
            'situacao'   => $situacao,
        ];
    }

    private function pessoa(string $tipo, string $nome, ?string $matricula, ?string $siape = null): int
    {
        return (int) model(PessoaModel::class, false)->insert([
            'tipo'      => $tipo,
            'nome'      => $nome,
            'matricula' => $matricula,
            'siape'     => $siape,
            'situacao'  => 'ativa',
        ]);
    }

    private function conta(string $nome, string $grupo): User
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

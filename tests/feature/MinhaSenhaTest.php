<?php

declare(strict_types=1);

namespace Tests\Feature;

use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use Config\Services;

/**
 * Troca da própria senha e troca obrigatória da senha temporária.
 *
 * @internal
 */
final class MinhaSenhaTest extends CIUnitTestCase
{
    use AuthenticationTesting;
    use DatabaseTestTrait;
    use FeatureTestTrait;

    private const SENHA_INICIAL = 'Senha-inicial-do-teste-93';
    private const SENHA_NOVA    = 'Lua-cheia-sobre-o-Madeira-27';

    protected $refresh   = true;
    protected $namespace = null;

    protected function setUp(): void
    {
        parent::setUp();

        // O serviço de autenticação é compartilhado e guardaria a conta de um teste anterior.
        Services::resetSingle('auth');
    }

    public function testSemLoginVaiParaOLogin(): void
    {
        $this->get('minha-senha')->assertRedirectTo(url_to('login'));
    }

    public function testSenhaTemporariaLevaParaMinhaSenha(): void
    {
        $conta = $this->conta('administrador');
        $conta->forcePasswordReset();

        $this->actingAs($conta)->get('/')->assertRedirectTo(url_to('senha.index'));
        $this->actingAs($conta)->get('auditoria')->assertRedirectTo(url_to('senha.index'));

        $tela = $this->actingAs($conta)->get('minha-senha');
        $tela->assertOK();
        $tela->assertSee('Crie uma senha só sua para continuar.');
    }

    public function testTrocaASenhaEEncerraATrocaObrigatoria(): void
    {
        $conta = $this->conta('usuario');
        $conta->forcePasswordReset();

        $resposta = $this->enviar($conta, self::SENHA_INICIAL, self::SENHA_NOVA);

        $resposta->assertRedirectTo(url_to('painel'));
        $resposta->assertSessionHas('success', 'Senha alterada.');

        $salva = $this->recarregar($conta);
        $this->assertTrue(service('passwords')->verify(self::SENHA_NOVA, (string) $salva->password_hash));
        $this->assertFalse($salva->requiresPasswordReset());
        $this->seeInDatabase('eventos_auditoria', [
            'modulo'      => 'contas',
            'acao'        => 'alterar_senha',
            'resultado'   => 'concluida',
            'usuario_id'  => $conta->id,
            'entidade_id' => $conta->id,
        ]);
    }

    public function testSenhaAtualErradaERecusadaERegistrada(): void
    {
        $conta = $this->conta('usuario');

        $resposta = $this->enviar($conta, 'nao-e-esta-a-senha', self::SENHA_NOVA);

        $resposta->assertRedirectTo(url_to('senha.index'));
        $resposta->assertSessionHas('error', 'A senha atual não confere.');
        $this->assertSenhaNaoMudou($conta);
        $this->seeInDatabase('eventos_auditoria', ['acao' => 'alterar_senha', 'resultado' => 'recusada']);
    }

    public function testSenhaFracaERecusadaSemAuditoria(): void
    {
        $conta = $this->conta('usuario');

        $resposta = $this->enviar($conta, self::SENHA_INICIAL, 'abc');

        $resposta->assertRedirectTo(url_to('senha.index'));
        $this->assertArrayHasKey('nova_senha', (array) session('errors'));
        $this->assertSenhaNaoMudou($conta);
        $this->dontSeeInDatabase('eventos_auditoria', ['acao' => 'alterar_senha']);
    }

    public function testConfirmacaoDiferenteERecusada(): void
    {
        $conta = $this->conta('usuario');
        $dados = $this->formulario(self::SENHA_INICIAL, self::SENHA_NOVA);
        $dados['confirmacao_senha'] = 'Outra-senha-qualquer-41';

        $this->actingAs($conta)->post('minha-senha', $dados)->assertRedirectTo(url_to('senha.index'));

        $erros = (array) session('errors');
        $this->assertSame('A confirmação não confere com a nova senha.', $erros['confirmacao_senha'] ?? null);
        $this->assertSenhaNaoMudou($conta);
    }

    public function testNovaSenhaIgualAAtualERecusada(): void
    {
        $conta = $this->conta('usuario');

        $resposta = $this->enviar($conta, self::SENHA_INICIAL, self::SENHA_INICIAL);

        $resposta->assertSessionHas('error', 'A nova senha precisa ser diferente da atual.');
    }

    private function enviar(User $conta, string $atual, string $nova): TestResponse
    {
        return $this->actingAs($conta)->post('minha-senha', $this->formulario($atual, $nova));
    }

    /**
     * @return array<string, string>
     */
    private function formulario(string $atual, string $nova): array
    {
        // CSRF fica ligado nos testes também: o token sai da sessão, como no formulário real.
        return [
            csrf_token()        => csrf_hash(),
            'senha_atual'       => $atual,
            'nova_senha'        => $nova,
            'confirmacao_senha' => $nova,
        ];
    }

    private function assertSenhaNaoMudou(User $conta): void
    {
        $salva = $this->recarregar($conta);
        $this->assertTrue(service('passwords')->verify(self::SENHA_INICIAL, (string) $salva->password_hash));
    }

    private function recarregar(User $conta): User
    {
        $salva = model(UserModel::class, false)->findById($conta->id);
        $this->assertInstanceOf(User::class, $salva);

        return $salva;
    }

    private function conta(string $grupo): User
    {
        $usuarios = model(UserModel::class, false);
        $usuarios->save(new User([
            'username' => 'membro_' . $grupo,
            'email'    => 'membro_' . $grupo . '@example.com',
            'password' => self::SENHA_INICIAL,
        ]));

        $conta = $usuarios->findById($usuarios->getInsertID());
        $conta->syncGroups($grupo);

        return $conta;
    }
}

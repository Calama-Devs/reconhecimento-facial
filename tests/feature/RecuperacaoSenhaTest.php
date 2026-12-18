<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\RecuperacaoSenhaService;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\Mock\MockEmail;
use CodeIgniter\Test\TestResponse;
use Config\Services;

/**
 * Recuperação de senha por link no e-mail.
 *
 * @internal
 */
final class RecuperacaoSenhaTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    private const SENHA_ANTIGA = 'Senha-antiga-da-pessoa-38';
    private const SENHA_NOVA   = 'Barco-no-rio-Madeira-ao-sol-64';

    protected $refresh   = true;
    protected $namespace = null;

    protected function setUp(): void
    {
        parent::setUp();

        // O e-mail falso do teste entra no lugar do real; os serviços que o usam são recriados.
        Services::injectMock('email', new MockEmail(config('Email')));
        Services::resetSingle('correio');
        Services::resetSingle('recuperacaoSenha');
        Services::resetSingle('auth');
        // O limitador de tentativas guardaria a contagem dos testes anteriores (mesmo IP).
        Services::resetSingle('throttler');
    }

    public function testLoginTemLinkParaRecuperar(): void
    {
        $this->get('login')->assertSee('Esqueci minha senha');
        $this->get('recuperar-senha')->assertOK();
    }

    public function testPedidoEnviaLinkEGuardaSoOHashDoToken(): void
    {
        $conta = $this->conta('ana');

        $resposta = $this->pedir('ANA@example.com');

        $resposta->assertOK();
        $resposta->assertSee('Se houver uma conta ativa com esse e-mail');

        $token = $this->tokenDoEmail();
        $this->seeInDatabase('auth_identities', [
            'user_id' => $conta->id,
            'type'    => RecuperacaoSenhaService::TIPO_IDENTIDADE,
            'secret'  => hash('sha256', $token),
        ]);
        $this->dontSeeInDatabase('auth_identities', ['secret' => $token]);
        $this->seeInDatabase('eventos_auditoria', ['acao' => 'solicitar_recuperacao', 'entidade_id' => $conta->id]);
    }

    public function testEmailSemContaTemAMesmaRespostaENaoEnvia(): void
    {
        $this->pedir('ninguem@example.com')->assertSee('Se houver uma conta ativa com esse e-mail');

        $this->assertEmpty(service('email')->archive);
    }

    public function testContaInativaNaoRecebeLink(): void
    {
        $conta = $this->conta('ana');
        model(UserModel::class, false)->update($conta->id, ['active' => 0]);

        $this->pedir('ana@example.com');

        $this->assertEmpty(service('email')->archive);
    }

    public function testLinkCriaANovaSenhaUmaVezSo(): void
    {
        $conta = $this->conta('ana');
        $conta->forcePasswordReset();
        $this->pedir('ana@example.com');
        $token = $this->tokenDoEmail();

        $this->get('redefinir-senha/' . $token)->assertSee('Salvar nova senha');

        $resposta = $this->salvar($token, self::SENHA_NOVA);

        $resposta->assertRedirectTo(url_to('login'));
        $salva = model(UserModel::class, false)->findById($conta->id);
        $this->assertTrue(service('passwords')->verify(self::SENHA_NOVA, (string) $salva->password_hash));
        $this->assertFalse($salva->requiresPasswordReset());
        $this->seeInDatabase('eventos_auditoria', [
            'acao'        => 'redefinir_senha',
            'usuario_id'  => $conta->id,
            'entidade_id' => $conta->id,
        ]);

        $this->get('redefinir-senha/' . $token)->assertSee('Link inválido');
    }

    public function testLinkExpiradoNaoVale(): void
    {
        $this->conta('ana');
        $this->pedir('ana@example.com');
        $token = $this->tokenDoEmail();

        $this->db->table('auth_identities')
            ->where('type', RecuperacaoSenhaService::TIPO_IDENTIDADE)
            ->update(['expires' => '2000-01-01 00:00:00']);

        $this->get('redefinir-senha/' . $token)->assertSee('Link inválido');
        $this->salvar($token, self::SENHA_NOVA)->assertSee('Link inválido');
    }

    public function testSenhaFracaERecusada(): void
    {
        $conta = $this->conta('ana');
        $this->pedir('ana@example.com');
        $token = $this->tokenDoEmail();

        // Tem 12 caracteres, mas usa o nome da pessoa.
        $this->salvar($token, 'ana-ana-ana-ana')->assertRedirectTo(url_to('senha.redefinir', $token));

        $salva = model(UserModel::class, false)->findById($conta->id);
        $this->assertTrue(service('passwords')->verify(self::SENHA_ANTIGA, (string) $salva->password_hash));
    }

    public function testTokenForaDoFormatoNaoVale(): void
    {
        $this->get('redefinir-senha/qualquer-coisa')->assertSee('Link inválido');
    }

    private function pedir(string $email): TestResponse
    {
        return $this->post('recuperar-senha', [csrf_token() => csrf_hash(), 'email' => $email]);
    }

    private function salvar(string $token, string $senha): TestResponse
    {
        return $this->post('redefinir-senha/' . $token, [
            csrf_token()        => csrf_hash(),
            'nova_senha'        => $senha,
            'confirmacao_senha' => $senha,
        ]);
    }

    private function tokenDoEmail(): string
    {
        $corpo = (string) (service('email')->archive['body'] ?? '');
        $encontrou = preg_match('#redefinir-senha/([0-9a-f]{64})#', $corpo, $achado);
        $this->assertSame(1, $encontrou, 'O e-mail não tem o link.');

        return $achado[1];
    }

    private function conta(string $nome): User
    {
        $usuarios = model(UserModel::class, false);
        $usuarios->save(new User([
            'username' => $nome,
            'email'    => $nome . '@example.com',
            'password' => self::SENHA_ANTIGA,
            'active'   => true,
        ]));

        return $usuarios->findById($usuarios->getInsertID());
    }
}

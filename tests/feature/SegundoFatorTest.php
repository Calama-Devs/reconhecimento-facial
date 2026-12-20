<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Authentication\SegundoFatorEmail;
use CodeIgniter\Shield\Authentication\Authenticators\Session;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\Mock\MockEmail;
use CodeIgniter\Test\TestResponse;
use Config\Services;

/**
 * Segundo fator por e-mail no login de superadmin e administrador.
 * Os testes o ligam, porque ele está desligado temporariamente na configuração (Auth::$segundoFatorLigado).
 *
 * @internal
 */
final class SegundoFatorTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    private const SENHA = 'Ponte-sobre-o-rio-Jamari-58';

    protected $refresh   = true;
    protected $namespace = null;

    protected function setUp(): void
    {
        parent::setUp();

        Services::injectMock('email', new MockEmail(config('Email')));
        Services::resetSingle('correio');
        Services::resetSingle('auth');
        Services::resetSingle('throttler');

        config('Auth')->segundoFatorLigado = true;
    }

    protected function tearDown(): void
    {
        auth('session')->logout();

        parent::tearDown();
    }

    public function testAdministradorRecebeCodigoEEntraComEle(): void
    {
        $conta = $this->conta('chefe', 'administrador');

        $this->entrar('chefe')->assertRedirectTo(url_to('auth-action-show'));
        $codigo = $this->codigoDoEmail();
        $this->assertFalse(auth()->loggedIn());

        $this->withSession()->get('auth/a/show')->assertSee('Código de acesso');

        $resposta = $this->confirmar($codigo);

        $this->assertSame(rtrim(url_to('painel'), '/'), rtrim($resposta->getRedirectUrl() ?? '', '/'));
        $this->assertTrue(auth()->loggedIn());
        $this->seeInDatabase('eventos_auditoria', ['acao' => 'entrar', 'usuario_id' => $conta->id]);
        $this->dontSeeInDatabase('auth_identities', ['user_id' => $conta->id, 'type' => Session::ID_TYPE_EMAIL_2FA]);
    }

    public function testCodigoErradoERecusadoEAuditado(): void
    {
        $conta = $this->conta('chefe', 'superadmin');
        $this->entrar('chefe');
        $codigo = $this->codigoDoEmail();

        $this->confirmar($this->outroCodigo($codigo))->assertRedirectTo(url_to('auth-action-show'));

        $this->assertFalse(auth()->loggedIn());
        $this->seeInDatabase('eventos_auditoria', [
            'acao'        => 'segundo_fator',
            'resultado'   => 'recusada',
            'entidade_id' => $conta->id,
        ]);
    }

    public function testCincoCodigosErradosEncerramASessao(): void
    {
        $conta = $this->conta('chefe', 'administrador');
        $this->entrar('chefe');
        $errado = $this->outroCodigo($this->codigoDoEmail());

        for ($tentativa = 1; $tentativa < 5; $tentativa++) {
            $this->confirmar($errado)->assertRedirectTo(url_to('auth-action-show'));
        }

        $this->confirmar($errado)->assertRedirectTo(url_to('login'));

        $this->assertFalse(auth()->loggedIn());
        $this->dontSeeInDatabase('auth_identities', ['user_id' => $conta->id, 'type' => Session::ID_TYPE_EMAIL_2FA]);
    }

    public function testCodigoExpiradoNaoVale(): void
    {
        $this->conta('chefe', 'administrador');
        $this->entrar('chefe');
        $codigo = $this->codigoDoEmail();

        $this->db->table('auth_identities')
            ->where('type', Session::ID_TYPE_EMAIL_2FA)
            ->update(['expires' => '2000-01-01 00:00:00']);

        $this->confirmar($codigo)->assertRedirectTo(url_to('auth-action-show'));
        $this->assertFalse(auth()->loggedIn());
    }

    public function testOutrosGruposEntramSemCodigo(): void
    {
        $this->conta('porteiro', 'recepcao');

        $resposta = $this->entrar('porteiro');

        $this->assertSame(rtrim(url_to('painel'), '/'), rtrim($resposta->getRedirectUrl() ?? '', '/'));
        $this->assertTrue(auth()->loggedIn());
        $this->assertEmpty(service('email')->archive);
    }

    public function testSoEmDesenvolvimentoDaParaDesligar(): void
    {
        $configuracao                                      = config('Auth');
        $configuracao->exigirSegundoFatorEmDesenvolvimento = false;

        $conta = $this->conta('chefe', 'superadmin');

        // Os testes rodam em "testing": a opção é ignorada e o segundo fator continua valendo.
        $this->assertTrue((new SegundoFatorEmail())->appliesTo($conta));
    }

    public function testDesligadoNaConfiguracaoSuperadminEntraSoComASenha(): void
    {
        config('Auth')->segundoFatorLigado = false;
        $this->conta('chefe', 'superadmin');

        $resposta = $this->entrar('chefe');

        $this->assertSame(rtrim(url_to('painel'), '/'), rtrim($resposta->getRedirectUrl() ?? '', '/'));
        $this->assertTrue(auth()->loggedIn());
        $this->assertEmpty(service('email')->archive);
    }

    private function entrar(string $nome): TestResponse
    {
        return $this->post('login', [
            csrf_token() => csrf_hash(),
            'email'      => $nome . '@example.com',
            'password'   => self::SENHA,
        ]);
    }

    private function confirmar(string $codigo): TestResponse
    {
        $dados = [csrf_token() => csrf_hash(), 'codigo' => $codigo];

        // Cada requisição de teste começa com sessão vazia; o login pendente fica na sessão.
        return $this->withSession()->post('auth/a/verify', $dados);
    }

    private function codigoDoEmail(): string
    {
        $corpo     = (string) (service('email')->archive['body'] ?? '');
        $encontrou = preg_match('/^(\d{6})\r?$/m', $corpo, $achado);
        $this->assertSame(1, $encontrou, 'O e-mail não tem o código.');

        return $achado[1];
    }

    private function outroCodigo(string $codigo): string
    {
        return sprintf('%06d', ((int) $codigo + 1) % 1_000_000);
    }

    private function conta(string $nome, string $grupo): User
    {
        $usuarios = model(UserModel::class, false);
        $usuarios->save(new User([
            'username' => $nome,
            'email'    => $nome . '@example.com',
            'password' => self::SENHA,
            'active'   => true,
        ]));
        $conta = $usuarios->findById($usuarios->getInsertID());
        $conta->addGroup($grupo);

        return $conta;
    }
}

<?php

declare(strict_types=1);

namespace App\Authentication;

use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Authentication\Actions\ActionInterface;
use CodeIgniter\Shield\Authentication\Actions\ConditionalActionInterface;
use CodeIgniter\Shield\Authentication\Authenticators\Session;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Entities\UserIdentity;
use CodeIgniter\Shield\Models\UserIdentityModel;
use LogicException;

/**
 * Segundo fator por e-mail no login das contas dos grupos listados em Auth::$gruposComSegundoFator.
 *
 * - O código de 6 dígitos é enviado assim que a senha é aceita e vale por 10 minutos.
 * - Depois de 5 códigos errados a sessão é encerrada e é preciso entrar de novo com a senha.
 * - Um código novo só pode ser pedido 1 minuto depois do anterior.
 * - Desligado em todos os ambientes com Auth::$segundoFatorLigado = false (temporário, ver Config\Auth).
 * - Em desenvolvimento também pode ser desligado com auth.exigirSegundoFatorEmDesenvolvimento = false.
 *
 * As rotas auth/a/* são do Shield e passam pelo limite de tentativas por IP (auth-rates).
 */
final class SegundoFatorEmail implements ActionInterface, ConditionalActionInterface
{
    private const TIPO              = Session::ID_TYPE_EMAIL_2FA;
    private const VALIDADE          = 10 * MINUTE;
    private const INTERVALO_REENVIO = MINUTE;
    private const MAXIMO_TENTATIVAS = 5;
    private const CHAVE_TENTATIVAS  = 'segundo_fator_tentativas';

    public function appliesTo(User $user): bool
    {
        $configuracao = config('Auth');

        if (! $configuracao->segundoFatorLigado) {
            return false;
        }

        if (ENVIRONMENT === 'development' && ! $configuracao->exigirSegundoFatorEmDesenvolvimento) {
            return false;
        }

        return array_intersect($user->getGroups() ?? [], $configuracao->gruposComSegundoFator) !== [];
    }

    public function show(): string
    {
        $this->contaPendente();

        return view('segundo_fator/verificar', ['validadeEmMinutos' => intdiv(self::VALIDADE, MINUTE)]);
    }

    /**
     * Envia um código novo.
     */
    public function handle(IncomingRequest $request): RedirectResponse
    {
        $conta      = $this->contaPendente();
        $identidade = $this->identidade($conta);

        if ($identidade instanceof UserIdentity && $this->enviadoHaPouco($identidade)) {
            return redirect()->route('auth-action-show')->with('error', 'Aguarde um minuto para pedir outro código.');
        }

        $this->createIdentity($conta);

        return redirect()->route('auth-action-show')->with('message', 'Enviamos um novo código para o seu e-mail.');
    }

    public function verify(IncomingRequest $request): RedirectResponse
    {
        $conta      = $this->contaPendente();
        $identidade = $this->identidade($conta);
        $codigo     = trim((string) $request->getPost('codigo'));

        if (! $identidade instanceof UserIdentity || $this->expirou($identidade)) {
            return redirect()->route('auth-action-show')->with('error', 'O código expirou. Peça um novo.');
        }

        if ($this->autenticador()->checkAction($identidade, $codigo)) {
            session()->remove(self::CHAVE_TENTATIVAS);

            return redirect()->to(config('Auth')->loginRedirect());
        }

        return $this->recusar($conta);
    }

    /**
     * Cria o código e o envia ao e-mail da conta. O Shield chama este método quando a senha é aceita.
     */
    public function createIdentity(User $user): string
    {
        $identidades = model(UserIdentityModel::class);
        $identidades->deleteIdentitiesByType($user, self::TIPO);

        $codigo = $identidades->createCodeIdentity(
            $user,
            [
                'type'    => self::TIPO,
                'name'    => 'login',
                'extra'   => 'Código de acesso enviado por e-mail.',
                'expires' => Time::now()->addSeconds(self::VALIDADE)->format('Y-m-d H:i:s'),
            ],
            static fn (): string => sprintf('%06d', random_int(0, 999_999)),
        );

        session()->remove(self::CHAVE_TENTATIVAS);

        service('correio')->enviar((string) $user->email, 'Código de acesso', 'segundo_fator/email', [
            'codigo'            => $codigo,
            'validadeEmMinutos' => intdiv(self::VALIDADE, MINUTE),
        ]);

        return $codigo;
    }

    public function getType(): string
    {
        return self::TIPO;
    }

    private function recusar(User $conta): RedirectResponse
    {
        $tentativas = (int) session(self::CHAVE_TENTATIVAS) + 1;
        service('auditoriaAutenticacao')->registrarFalhaSegundoFator($conta);

        if ($tentativas < self::MAXIMO_TENTATIVAS) {
            session()->set(self::CHAVE_TENTATIVAS, $tentativas);

            return redirect()->route('auth-action-show')->with('error', 'Código incorreto.');
        }

        model(UserIdentityModel::class)->deleteIdentitiesByType($conta, self::TIPO);
        session()->remove(self::CHAVE_TENTATIVAS);
        auth('session')->logout();

        return redirect()->route('login')->with('error', 'Muitos códigos incorretos. Entre de novo.');
    }

    private function enviadoHaPouco(UserIdentity $identidade): bool
    {
        return $identidade->created_at !== null
            && $identidade->created_at->addSeconds(self::INTERVALO_REENVIO)->isAfter(Time::now());
    }

    private function expirou(UserIdentity $identidade): bool
    {
        return $identidade->expires === null || $identidade->expires->isBefore(Time::now());
    }

    private function identidade(User $conta): ?UserIdentity
    {
        return model(UserIdentityModel::class)->getIdentityByType($conta, self::TIPO);
    }

    private function contaPendente(): User
    {
        $conta = $this->autenticador()->getPendingUser();

        if (! $conta instanceof User) {
            throw new LogicException('Não há login pendente.');
        }

        return $conta;
    }

    private function autenticador(): Session
    {
        $autenticador = auth('session')->getAuthenticator();

        if (! $autenticador instanceof Session) {
            throw new LogicException('O segundo fator exige o autenticador de sessão.');
        }

        return $autenticador;
    }
}

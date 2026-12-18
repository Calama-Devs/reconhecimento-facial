<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */

// Rotas do Shield, sem:
// - register: contas são criadas só pelo administrador;
// - magic-link: volta junto com o envio de e-mail (recuperação de senha);
// - logout por GET: sai só por POST, com token CSRF (abaixo).
service('auth')->routes($routes, ['except' => ['register', 'magic-link', 'logout']]);

$routes->post('logout', '\CodeIgniter\Shield\Controllers\LoginController::logoutAction', ['as' => 'logout']);

// Tudo o que está aqui dentro exige login.
$routes->group('', ['filter' => 'session'], static function (RouteCollection $routes): void {
    // Troca da própria senha: única tela liberada enquanto a senha temporária não for trocada.
    $routes->get('minha-senha', 'SenhaController::index', ['as' => 'senha.index']);
    $routes->post('minha-senha', 'SenhaController::atualizar', ['as' => 'senha.atualizar', 'filter' => 'auth-rates']);

    // force-reset: com senha temporária, a conta é levada para minha-senha.
    $routes->group('', ['filter' => 'force-reset'], static function (RouteCollection $routes): void {
        $routes->get('/', 'PainelController::index', ['as' => 'painel']);

        $routes->get('contas', 'ContaController::index', [
            'as'     => 'contas.index',
            'filter' => 'permission:contas.consultar',
        ]);
        $routes->get('contas/nova', 'ContaController::nova', [
            'as'     => 'contas.nova',
            'filter' => 'permission:contas.criar',
        ]);
        $routes->post('contas', 'ContaController::criar', [
            'as'     => 'contas.criar',
            'filter' => 'permission:contas.criar',
        ]);

        $routes->get('auditoria', 'AuditoriaController::index', [
            'as'     => 'auditoria.index',
            'filter' => 'permission:auditoria.consultar',
        ]);
    });
});

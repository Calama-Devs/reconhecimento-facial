<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */

// Rotas do Shield, sem:
// - register: contas são criadas só pelo administrador;
// - magic-link: volta junto com o envio de e-mail (recuperação de senha);
// - logout por GET: sai só por POST, com token CSRF (abaixo).
service('auth')->routes($routes, ['except' => ['register', 'magic-link', 'logout']]);

$routes->post('logout', '\CodeIgniter\Shield\Controllers\LoginController::logoutAction', ['as' => 'logout']);

// Recuperação de senha por e-mail: sem login, com limite de tentativas por IP (auth-rates).
$routes->get('recuperar-senha', 'RecuperacaoSenhaController::solicitar', ['as' => 'senha.recuperar']);
$routes->post('recuperar-senha', 'RecuperacaoSenhaController::enviar', ['as' => 'senha.solicitar', 'filter' => 'auth-rates']);
$routes->get('redefinir-senha/(:segment)', 'RecuperacaoSenhaController::redefinir/$1', ['as' => 'senha.redefinir']);
$routes->post('redefinir-senha/(:segment)', 'RecuperacaoSenhaController::salvar/$1', [
    'as'     => 'senha.salvar',
    'filter' => 'auth-rates',
]);

// Tudo o que está aqui dentro exige login.
$routes->group('', ['filter' => 'session'], static function (RouteCollection $routes): void {
    // Troca da própria senha: única tela liberada enquanto a senha temporária não for trocada.
    $routes->get('minha-senha', 'SenhaController::index', ['as' => 'senha.index']);
    $routes->post('minha-senha', 'SenhaController::atualizar', ['as' => 'senha.atualizar', 'filter' => 'auth-rates']);

    // force-reset: com senha temporária, a conta é levada para minha-senha.
    $routes->group('', ['filter' => 'force-reset'], static function (RouteCollection $routes): void {
        $routes->get('/', 'PainelController::index', ['as' => 'painel']);

        $routes->get('pessoas', 'PessoaController::index', [
            'as'     => 'pessoas.index',
            'filter' => 'permission:pessoas.consultar',
        ]);
        $routes->group('pessoas', ['filter' => 'permission:pessoas.editar'], static function (RouteCollection $routes): void {
            $routes->get('nova', 'PessoaController::nova', ['as' => 'pessoas.nova']);
            $routes->post('/', 'PessoaController::criar', ['as' => 'pessoas.criar']);
            $routes->get('(:num)/editar', 'PessoaController::editar/$1', ['as' => 'pessoas.editar']);
            $routes->post('(:num)', 'PessoaController::atualizar/$1', ['as' => 'pessoas.atualizar']);
            // O Service confere também faces.excluir: a exclusão apaga as fotos e os vetores.
            $routes->post('(:num)/excluir', 'PessoaController::excluir/$1', ['as' => 'pessoas.excluir']);
        });

        $routes->group('pessoas/(:num)/rosto', ['filter' => 'permission:faces.cadastrar'], static function (RouteCollection $routes): void {
            $routes->get('/', 'RostoController::cadastrar/$1', ['as' => 'rostos.cadastrar']);
            $routes->post('avaliar', 'RostoController::avaliar/$1', ['as' => 'rostos.avaliar']);
            $routes->post('/', 'RostoController::salvar/$1', ['as' => 'rostos.salvar']);
        });

        $routes->group('pessoas/(:num)/fotos', ['filter' => 'permission:faces.consultar'], static function (RouteCollection $routes): void {
            $routes->get('/', 'FotoController::index/$1', ['as' => 'fotos.index']);
            $routes->get('(:num)', 'FotoController::imagem/$1/$2', ['as' => 'fotos.imagem']);
        });
        $routes->group('pessoas/(:num)/fotos', ['filter' => 'permission:faces.excluir'], static function (RouteCollection $routes): void {
            $routes->post('excluir', 'FotoController::excluirTodas/$1', ['as' => 'fotos.excluirTodas']);
            $routes->post('(:num)/excluir', 'FotoController::excluir/$1/$2', ['as' => 'fotos.excluir']);
        });

        $routes->group('quem-sou-eu', ['filter' => 'permission:laboratorio.usar'], static function (RouteCollection $routes): void {
            $routes->get('/', 'LaboratorioController::quemSouEu', ['as' => 'laboratorio.quemSouEu']);
            $routes->post('identificar', 'LaboratorioController::identificar', ['as' => 'laboratorio.identificar']);
        });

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

        // Grupos, desativação e senha de outra conta: só com acessos.administrar.
        $routes->group('', ['filter' => 'permission:acessos.administrar'], static function (RouteCollection $routes): void {
            $routes->get('contas/(:num)/acessos', 'AcessoController::editar/$1', ['as' => 'acessos.editar']);
            $routes->post('contas/(:num)/grupos', 'AcessoController::alterarGrupos/$1', ['as' => 'acessos.grupos']);
            $routes->post('contas/(:num)/desativar', 'AcessoController::desativar/$1', ['as' => 'acessos.desativar']);
            $routes->post('contas/(:num)/reativar', 'AcessoController::reativar/$1', ['as' => 'acessos.reativar']);
            $routes->post('contas/(:num)/nova-senha', 'AcessoController::gerarNovaSenha/$1', ['as' => 'acessos.senha']);
            $routes->get('permissoes', 'PermissaoController::index', ['as' => 'permissoes.index']);
        });

        $routes->get('auditoria', 'AuditoriaController::index', [
            'as'     => 'auditoria.index',
            'filter' => 'permission:auditoria.consultar',
        ]);
    });
});

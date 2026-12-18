<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */

// Rotas do Shield: login, logout, link mágico e ações de autenticação.
// O cadastro aberto está desligado em Config\Auth::$allowRegistration.
service('auth')->routes($routes);

// Tudo o que está aqui dentro exige login.
$routes->group('', ['filter' => 'session'], static function (RouteCollection $routes): void {
    $routes->get('/', 'Home::index', ['as' => 'inicio']);
});

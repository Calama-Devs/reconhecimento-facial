<?php

declare(strict_types=1);

namespace App\Controllers;

/**
 * Quadro, só de leitura, das permissões de cada grupo (definidas em Config\AuthGroups).
 */
final class PermissaoController extends BaseController
{
    public function index(): string
    {
        $configuracao = config('AuthGroups');

        return view('permissao/index', [
            'grupos'     => $configuracao->groups,
            'permissoes' => $configuracao->permissions,
            'matriz'     => $configuracao->matrix,
        ]);
    }
}

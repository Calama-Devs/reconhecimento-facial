<?php

declare(strict_types=1);

namespace App\Controllers;

/**
 * Página inicial depois do login.
 */
final class PainelController extends BaseController
{
    public function index(): string
    {
        return view('painel/index');
    }
}

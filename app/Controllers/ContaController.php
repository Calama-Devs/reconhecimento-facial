<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\ContaService;

/**
 * Contas de usuário. As permissões são conferidas nas rotas (contas.*).
 */
final class ContaController extends BaseController
{
    private const POR_PAGINA = 25;

    public function index(): string
    {
        $filtros = [
            'pesquisa' => trim((string) $this->request->getGet('pesquisa')),
            'situacao' => trim((string) $this->request->getGet('situacao')),
        ];

        $valido = $this->validateData($filtros, 'filtrosContas');
        $aplicados = $valido ? array_filter($filtros, static fn (string $valor): bool => $valor !== '') : [];

        $lista = service('contas')->listarContas($aplicados, self::POR_PAGINA);

        return view('conta/index', [
            'contas'    => $lista['contas'],
            'paginador' => $lista['paginador'],
            'filtros'   => $filtros + ['situacao' => ''],
            'situacao'  => $aplicados['situacao'] ?? 'ativas',
            'situacoes' => ContaService::SITUACOES,
            'erros'     => $valido ? [] : $this->validator->getErrors(),
        ]);
    }
}

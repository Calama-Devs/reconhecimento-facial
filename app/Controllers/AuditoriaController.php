<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\EventoAuditoriaModel;

/**
 * Consulta da auditoria (permissão auditoria.consultar, conferida na rota).
 */
final class AuditoriaController extends BaseController
{
    private const POR_PAGINA = 25;
    private const CAMPOS_FILTRO = ['data_inicio', 'data_fim', 'modulo', 'acao', 'resultado', 'usuario_id'];

    public function index(): string
    {
        $filtros = $this->lerFiltros();
        $valido  = $this->validateData($filtros, 'filtrosAuditoria');
        $eventos = model(EventoAuditoriaModel::class);

        $lista = $eventos->filtrar($valido ? $filtros : [])->paginate(self::POR_PAGINA);

        return view('auditoria/index', [
            'eventos'    => $lista,
            'paginador'  => $eventos->pager,
            'filtros'    => $filtros,
            'erros'      => $valido ? [] : $this->validator->getErrors(),
            'opcoes'     => $eventos->opcoesDeFiltro(),
            'resultados' => EventoAuditoriaModel::RESULTADOS,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function lerFiltros(): array
    {
        $filtros = [];

        foreach (self::CAMPOS_FILTRO as $campo) {
            $valor           = $this->request->getGet($campo);
            $filtros[$campo] = is_string($valor) ? trim($valor) : '';
        }

        return $filtros;
    }
}

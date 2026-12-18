<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;
use CodeIgniter\Validation\StrictRules\CreditCardRules;
use CodeIgniter\Validation\StrictRules\FileRules;
use CodeIgniter\Validation\StrictRules\FormatRules;
use CodeIgniter\Validation\StrictRules\Rules;

class Validation extends BaseConfig
{
    // --------------------------------------------------------------------
    // Setup
    // --------------------------------------------------------------------

    /**
     * Stores the classes that contain the
     * rules that are available.
     *
     * @var list<string>
     */
    public array $ruleSets = [
        Rules::class,
        FormatRules::class,
        FileRules::class,
        CreditCardRules::class,
    ];

    /**
     * Specifies the views that are used to display the
     * errors.
     *
     * @var array<string, string>
     */
    public array $templates = [
        'list'   => 'CodeIgniter\Validation\Views\list',
        'single' => 'CodeIgniter\Validation\Views\single',
    ];

    // --------------------------------------------------------------------
    // Rules
    // --------------------------------------------------------------------

    // --------------------------------------------------------------------
    // Grupos de regras do sistema
    // --------------------------------------------------------------------

    /**
     * Filtros da consulta de auditoria (todos opcionais).
     *
     * @var array<string, array<string, array<string, string>|string>>
     */
    public array $filtrosAuditoria = [
        'data_inicio' => [
            'rules'  => 'permit_empty|valid_date[Y-m-d]',
            'errors' => ['valid_date' => 'Informe a data inicial no formato dd/mm/aaaa.'],
        ],
        'data_fim' => [
            'rules'  => 'permit_empty|valid_date[Y-m-d]',
            'errors' => ['valid_date' => 'Informe a data final no formato dd/mm/aaaa.'],
        ],
        'modulo' => [
            'rules'  => 'permit_empty|alpha_dash|max_length[50]',
            'errors' => ['alpha_dash' => 'Módulo inválido.', 'max_length' => 'Módulo inválido.'],
        ],
        'acao' => [
            'rules'  => 'permit_empty|alpha_dash|max_length[50]',
            'errors' => ['alpha_dash' => 'Ação inválida.', 'max_length' => 'Ação inválida.'],
        ],
        'resultado' => [
            'rules'  => 'permit_empty|in_list[concluida,recusada,erro]',
            'errors' => ['in_list' => 'Resultado inválido.'],
        ],
        'usuario_id' => [
            'rules'  => 'permit_empty|is_natural_no_zero',
            'errors' => ['is_natural_no_zero' => 'Conta inválida.'],
        ],
    ];
}

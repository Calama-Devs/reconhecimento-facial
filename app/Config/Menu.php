<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Itens do menu lateral, no formato do PlanIFica Hub.
 *
 * Campos de cada item:
 * - categoria:   (opcional) título da seção, mostrado antes do primeiro item dela;
 * - titulo:      texto do menu;
 * - rota:        nome da rota ('as') em Config\Routes;
 * - padraoAtivo: padrão de url_is() que marca o item como ativo;
 * - icone:       classes do ícone MDI;
 * - permissao:   null para qualquer conta logada, ou permissão (ou lista) do Shield.
 */
class Menu extends BaseConfig
{
    /**
     * @var list<array{categoria?: string, titulo: string, rota: string, padraoAtivo: string, icone: string, permissao: string|list<string>|null}>
     */
    public array $itens = [
        [
            'categoria'   => 'Menu',
            'titulo'      => 'Painel',
            'rota'        => 'painel',
            'padraoAtivo' => '/',
            'icone'       => 'mdi mdi-home text-primary',
            'permissao'   => null,
        ],
        [
            'categoria'   => 'Cadastros',
            'titulo'      => 'Pessoas',
            'rota'        => 'pessoas.index',
            'padraoAtivo' => 'pessoas*',
            'icone'       => 'mdi mdi-account-box text-success',
            'permissao'   => 'pessoas.consultar',
        ],
        [
            'categoria'   => 'Laboratório',
            'titulo'      => 'Quem sou eu?',
            'rota'        => 'laboratorio.quemSouEu',
            'padraoAtivo' => 'quem-sou-eu*',
            'icone'       => 'mdi mdi-face-recognition text-warning',
            'permissao'   => 'laboratorio.usar',
        ],
        [
            'categoria'   => 'Administração',
            'titulo'      => 'Contas',
            'rota'        => 'contas.index',
            'padraoAtivo' => 'contas*',
            'icone'       => 'mdi mdi-account-multiple text-info',
            'permissao'   => 'contas.consultar',
        ],
        [
            'categoria'   => 'Administração',
            'titulo'      => 'Permissões',
            'rota'        => 'permissoes.index',
            'padraoAtivo' => 'permissoes*',
            'icone'       => 'mdi mdi-shield-key text-danger',
            'permissao'   => 'acessos.administrar',
        ],
        [
            'categoria'   => 'Administração',
            'titulo'      => 'Auditoria',
            'rota'        => 'auditoria.index',
            'padraoAtivo' => 'auditoria*',
            'icone'       => 'mdi mdi-history text-warning',
            'permissao'   => 'auditoria.consultar',
        ],
    ];
}

<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Shield\Config\AuthGroups as ShieldAuthGroups;

/**
 * Grupos, permissões e matriz de concessão do Sistema de Acesso.
 *
 * Regras (padrão do PlanIFica Hub, docs/padroes/permissoes.md):
 * - permissão no formato `contexto.acao`, em português, minúsculas e sem acento;
 * - identificador estável: não renomeie nem remova, porque vínculos gravados no banco dependem dele;
 * - concessão explícita por grupo, sem curinga (`faces.*`), pelo menor privilégio;
 * - no código, sempre `can('contexto.acao')`, nunca o nome do grupo.
 */
class AuthGroups extends ShieldAuthGroups
{
    /**
     * Grupo de toda conta nova. Não tem permissão nenhuma: o acesso só chega
     * quando um administrador inclui a conta num grupo de trabalho.
     */
    public string $defaultGroup = 'usuario';

    /**
     * @var array<string, array<string, string>>
     */
    public array $groups = [
        'superadmin' => [
            'title'       => 'Superadministrador',
            'description' => 'Configuração geral e gestão de administradores e acessos.',
        ],
        'administrador' => [
            'title'       => 'Administrador',
            'description' => 'Cadastros de pessoas, contas e liberações de acesso.',
        ],
        'recepcao' => [
            'title'       => 'Recepção',
            'description' => 'Agentes da recepção: cadastram rostos e identificam pessoas.',
        ],
        'cadastrador' => [
            'title'       => 'Cadastrador',
            'description' => 'Cadastro de rosto pelo celular em outros setores, como o DPI.',
        ],
        'sistema' => [
            'title'       => 'Sistema',
            'description' => 'Contas técnicas do RIF, do agente local e dos dispositivos.',
        ],
        'usuario' => [
            'title'       => 'Usuário',
            'description' => 'Grupo padrão de contas novas, só com o laboratório facial (temporário).',
        ],
    ];

    /**
     * @var array<string, string>
     */
    public array $permissions = [
        'pessoas.consultar'   => 'Consultar a lista e os dados das pessoas cadastradas',
        'pessoas.editar'      => 'Cadastrar e alterar pessoas',
        'faces.cadastrar'     => 'Cadastrar fotos de rosto de uma pessoa',
        'faces.consultar'     => 'Ver as fotos de rosto cadastradas',
        'faces.excluir'       => 'Excluir fotos de rosto e vetores faciais',
        'faces.identificar'   => 'Identificar uma pessoa pelo rosto',
        'contas.consultar'    => 'Consultar a lista e os dados das contas de usuário',
        'contas.criar'        => 'Criar novas contas de usuário',
        'acessos.administrar' => 'Conceder e remover grupos e permissões das contas de usuário',
        'auditoria.consultar' => 'Consultar os registros de auditoria',
        'laboratorio.usar'    => 'Usar o laboratório facial para testes e medições',
        'api.identificar'     => 'Identificar pessoas pela API de sistemas e dispositivos',
    ];

    /**
     * Temporário, decidido em 19/12/2026: laboratorio.usar liberado para todos os grupos com tela
     * (fora o sistema), para os testes de calibragem. Retirar antes do uso no campus.
     *
     * @var array<string, list<string>>
     */
    public array $matrix = [
        'superadmin' => [
            'pessoas.consultar',
            'pessoas.editar',
            'faces.cadastrar',
            'faces.consultar',
            'faces.excluir',
            'faces.identificar',
            'contas.consultar',
            'contas.criar',
            'acessos.administrar',
            'auditoria.consultar',
            'laboratorio.usar',
            'api.identificar',
        ],
        'administrador' => [
            'pessoas.consultar',
            'pessoas.editar',
            'faces.cadastrar',
            'faces.consultar',
            'faces.excluir',
            'faces.identificar',
            'contas.consultar',
            'contas.criar',
            'auditoria.consultar',
            'laboratorio.usar',
        ],
        'recepcao' => [
            'pessoas.consultar',
            'faces.cadastrar',
            'faces.identificar',
            'laboratorio.usar',
        ],
        'cadastrador' => [
            'pessoas.consultar',
            'faces.cadastrar',
            'laboratorio.usar',
        ],
        'sistema' => [
            'api.identificar',
        ],
        'usuario' => [
            'laboratorio.usar',
        ],
    ];
}

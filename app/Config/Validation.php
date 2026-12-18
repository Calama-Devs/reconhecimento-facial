<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;
use CodeIgniter\Validation\StrictRules\CreditCardRules;
use CodeIgniter\Validation\StrictRules\FileRules;
use CodeIgniter\Validation\StrictRules\FormatRules;
use CodeIgniter\Validation\StrictRules\Rules;
use CodeIgniter\Shield\Authentication\Passwords\ValidationRules as PasswordRules;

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
        PasswordRules::class,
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
     * Troca da própria senha. Sem trim nem regra de formato: a senha vale como foi digitada.
     *
     * @var array<string, array<string, array<string, string>|string>>
     */
    public array $trocaSenha = [
        'senha_atual' => [
            'rules'  => 'required',
            'errors' => ['required' => 'Informe a senha atual.'],
        ],
        'nova_senha' => [
            'rules'  => 'required|max_byte[72]|strong_password',
            'errors' => ['required' => 'Informe a nova senha.', 'max_byte' => 'A nova senha é longa demais.'],
        ],
        'confirmacao_senha' => [
            'rules'  => 'required|matches[nova_senha]',
            'errors' => [
                'required' => 'Repita a nova senha.',
                'matches'  => 'A confirmação não confere com a nova senha.',
            ],
        ],
    ];

    /**
     * Pedido de link de recuperação de senha.
     *
     * @var array<string, array<string, array<string, string>|string>>
     */
    public array $solicitacaoRecuperacao = [
        'email' => [
            'rules'  => 'required|max_length[254]|valid_email',
            'errors' => [
                'required'    => 'Informe o e-mail.',
                'max_length'  => 'Informe um e-mail válido.',
                'valid_email' => 'Informe um e-mail válido.',
            ],
        ],
    ];

    /**
     * Nova senha pelo link de recuperação. A força é conferida no Service, que conhece a conta.
     *
     * @var array<string, array<string, array<string, string>|string>>
     */
    public array $redefinicaoSenha = [
        'nova_senha' => [
            'rules'  => 'required|min_length[12]|max_byte[72]',
            'errors' => [
                'required'   => 'Informe a nova senha.',
                'min_length' => 'A nova senha precisa ter pelo menos 12 caracteres.',
                'max_byte'   => 'A nova senha é longa demais.',
            ],
        ],
        'confirmacao_senha' => [
            'rules'  => 'required|matches[nova_senha]',
            'errors' => [
                'required' => 'Repita a nova senha.',
                'matches'  => 'A confirmação não confere com a nova senha.',
            ],
        ],
    ];

    /**
     * Nova conta. O controller já entrega os dois campos sem espaços e em minúsculas.
     *
     * @var array<string, array<string, array<string, string>|string>>
     */
    public array $contaNova = [
        'username' => [
            'rules'  => 'required|min_length[3]|max_length[30]|regex_match[/\A[a-z0-9.]+\z/]|is_unique[users.username]',
            'errors' => [
                'required'    => 'Informe o nome de usuário.',
                'min_length'  => 'O nome de usuário precisa ter de 3 a 30 caracteres.',
                'max_length'  => 'O nome de usuário precisa ter de 3 a 30 caracteres.',
                'regex_match' => 'Use só letras sem acento, números e ponto no nome de usuário.',
                'is_unique'   => 'Já existe uma conta com esse nome de usuário.',
            ],
        ],
        'email' => [
            'rules'  => 'required|max_length[254]|valid_email|is_unique[auth_identities.secret]',
            'errors' => [
                'required'    => 'Informe o e-mail.',
                'max_length'  => 'O e-mail é longo demais.',
                'valid_email' => 'Informe um e-mail válido.',
                'is_unique'   => 'Já existe uma conta com esse e-mail.',
            ],
        ],
    ];

    /**
     * Filtros da lista de contas (todos opcionais).
     *
     * @var array<string, array<string, array<string, string>|string>>
     */
    public array $filtrosContas = [
        'pesquisa' => [
            'rules'  => 'permit_empty|max_length[100]',
            'errors' => ['max_length' => 'A pesquisa pode ter no máximo 100 caracteres.'],
        ],
        'situacao' => [
            'rules'  => 'permit_empty|in_list[ativas,inativas,todas]',
            'errors' => ['in_list' => 'Situação inválida.'],
        ],
    ];

    /**
     * Filtros da lista de pessoas (todos opcionais).
     *
     * @var array<string, array<string, array<string, string>|string>>
     */
    public array $identificacaoLaboratorio = [
        'limiar' => [
            'rules'  => 'permit_empty|decimal|greater_than_equal_to[0]|less_than_equal_to[1]',
            'errors' => [
                'decimal'               => 'O limiar deve ser um número entre 0 e 1.',
                'greater_than_equal_to' => 'O limiar deve ser um número entre 0 e 1.',
                'less_than_equal_to'    => 'O limiar deve ser um número entre 0 e 1.',
            ],
        ],
        'margem' => [
            'rules'  => 'permit_empty|decimal|greater_than_equal_to[0]|less_than_equal_to[0.5]',
            'errors' => [
                'decimal'               => 'A margem deve ser um número entre 0 e 0,5.',
                'greater_than_equal_to' => 'A margem deve ser um número entre 0 e 0,5.',
                'less_than_equal_to'    => 'A margem deve ser um número entre 0 e 0,5.',
            ],
        ],
        'tempo_navegador' => [
            'rules'  => 'permit_empty|decimal|greater_than_equal_to[0]|less_than_equal_to[60000]',
            'errors' => [
                'decimal'               => 'Tempo do navegador inválido.',
                'greater_than_equal_to' => 'Tempo do navegador inválido.',
                'less_than_equal_to'    => 'Tempo do navegador inválido.',
            ],
        ],
    ];

    /**
     * @var array<string, array<string, array<string, string>|string>>
     */
    public array $filtrosPessoas = [
        'pesquisa' => [
            'rules'  => 'permit_empty|max_length[100]',
            'errors' => ['max_length' => 'A pesquisa pode ter no máximo 100 caracteres.'],
        ],
        'tipo' => [
            'rules'  => 'permit_empty|in_list[aluno,servidor,visitante]',
            'errors' => ['in_list' => 'Tipo inválido.'],
        ],
        'situacao' => [
            'rules'  => 'permit_empty|in_list[ativa,inativa,todas]',
            'errors' => ['in_list' => 'Situação inválida.'],
        ],
    ];

    /**
     * Cadastro de pessoa: campos comuns. O campo-chave (matrícula ou SIAPE) vem do grupo do tipo.
     *
     * @var array<string, array<string, array<string, string>|string>>
     */
    public array $pessoa = [
        // Marcador {id} das regras de unicidade: 0 no cadastro, o id da pessoa na edição.
        'id' => [
            'rules' => 'required|is_natural',
        ],
        'tipo' => [
            'rules'  => 'required|in_list[aluno,servidor]',
            'errors' => ['required' => 'Escolha o tipo.', 'in_list' => 'Escolha aluno ou servidor.'],
        ],
        'nome' => [
            'rules'  => "required|min_length[3]|max_length[150]|regex_match[/\\A\\p{L}[\\p{L} .'-]*\\z/u]",
            'errors' => [
                'required'    => 'Informe o nome.',
                'min_length'  => 'O nome precisa ter pelo menos 3 letras.',
                'max_length'  => 'O nome pode ter no máximo 150 caracteres.',
                'regex_match' => 'Use só letras, espaços, ponto, apóstrofo e hífen no nome.',
            ],
        ],
    ];

    /**
     * @var array<string, array<string, array<string, string>|string>>
     */
    public array $pessoaSituacao = [
        'situacao' => [
            'rules'  => 'required|in_list[ativa,inativa]',
            'errors' => ['required' => 'Escolha a situação.', 'in_list' => 'Situação inválida.'],
        ],
    ];

    /**
     * Matrícula do aluno (a do RIF). Única, mesmo entre pessoas excluídas.
     *
     * @var array<string, array<string, array<string, string>|string>>
     */
    public array $pessoaMatricula = [
        'matricula' => [
            'rules'  => 'required|min_length[4]|max_length[30]|alpha_numeric|is_unique[pessoas.matricula,id,{id}]',
            'errors' => [
                'required'      => 'Informe a matrícula.',
                'min_length'    => 'A matrícula precisa ter pelo menos 4 caracteres.',
                'max_length'    => 'A matrícula pode ter no máximo 30 caracteres.',
                'alpha_numeric' => 'Use só letras e números na matrícula.',
                'is_unique'     => 'Já existe uma pessoa com esta matrícula.',
            ],
        ],
    ];

    /**
     * Matrícula SIAPE do servidor. Única, mesmo entre pessoas excluídas.
     *
     * @var array<string, array<string, array<string, string>|string>>
     */
    public array $pessoaSiape = [
        'siape' => [
            'rules'  => 'required|regex_match[/\\A[0-9]{5,8}\\z/]|is_unique[pessoas.siape,id,{id}]',
            'errors' => [
                'required'    => 'Informe o SIAPE.',
                'regex_match' => 'O SIAPE tem de 5 a 8 números.',
                'is_unique'   => 'Já existe uma pessoa com este SIAPE.',
            ],
        ],
    ];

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

<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/**
 * Pessoas do campus. Exclusão lógica; quem criou e quem alterou vêm do Service.
 */
final class PessoaModel extends Model
{
    public const TIPOS = [
        'aluno'     => 'Aluno',
        'servidor'  => 'Servidor',
        'visitante' => 'Visitante',
    ];

    public const SITUACOES = [
        'ativa'   => 'Ativa',
        'inativa' => 'Inativa',
    ];

    protected $table            = 'pessoas';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = true;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'tipo',
        'nome',
        'matricula',
        'siape',
        'documento',
        'situacao',
        'validade_ate',
        'ultimo_acesso_em',
        'created_by',
        'updated_by',
    ];
    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
}

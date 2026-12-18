<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;
use LogicException;

/**
 * Eventos de auditoria. Só inclusão: alterar ou apagar lança exceção.
 */
final class EventoAuditoriaModel extends Model
{
    protected $table            = 'eventos_auditoria';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'modulo',
        'usuario_id',
        'dispositivo_id',
        'acao',
        'entidade_tipo',
        'entidade_id',
        'descricao',
        'resultado',
        'ip',
        'agente',
        'created_at',
        'hash_anterior',
        'hash',
    ];

    // created_at vem pronto do AuditoriaService, com microssegundos e dentro do hash.
    protected $useTimestamps = false;

    protected $validationRules = [
        'modulo'         => 'required|string|max_length[50]',
        'usuario_id'     => 'permit_empty|is_natural_no_zero',
        'dispositivo_id' => 'permit_empty|is_natural_no_zero',
        'acao'           => 'required|string|max_length[50]',
        'entidade_tipo'  => 'required|string|max_length[50]',
        'entidade_id'    => 'permit_empty|string|max_length[100]',
        'descricao'      => 'required|string',
        'resultado'      => 'required|in_list[concluida,recusada,erro]',
        'ip'             => 'permit_empty|valid_ip',
        'agente'         => 'permit_empty|string|max_length[255]',
        'created_at'     => 'required|string',
        'hash_anterior'  => 'required|exact_length[64]',
        'hash'           => 'required|exact_length[64]',
    ];

    protected $validationMessages = [
        'resultado' => ['in_list' => 'O resultado deve ser concluida, recusada ou erro.'],
    ];

    protected $beforeUpdate = ['impedirAlteracao'];
    protected $beforeDelete = ['impedirAlteracao'];

    /**
     * @param array<string, mixed> $dados
     */
    protected function impedirAlteracao(array $dados): never
    {
        throw new LogicException('Eventos de auditoria não podem ser alterados nem apagados.');
    }
}

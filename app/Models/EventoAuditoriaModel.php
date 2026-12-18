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

    /**
     * Rótulos dos resultados, para a tela.
     */
    public const RESULTADOS = ['concluida' => 'Concluída', 'recusada' => 'Recusada', 'erro' => 'Erro'];

    protected $beforeUpdate = ['impedirAlteracao'];
    protected $beforeDelete = ['impedirAlteracao'];

    /**
     * @param array<string, mixed> $dados
     */
    protected function impedirAlteracao(array $dados): never
    {
        throw new LogicException('Eventos de auditoria não podem ser alterados nem apagados.');
    }

    /**
     * Aplica os filtros da consulta, já validados, e ordena do mais novo para o mais antigo.
     * Traz o nome de usuário da conta como "conta".
     *
     * @param array<string, string> $filtros data_inicio e data_fim (Y-m-d), modulo, acao, resultado, usuario_id
     */
    public function filtrar(array $filtros): self
    {
        $this->select('eventos_auditoria.*, users.username AS conta')
            ->join('users', 'users.id = eventos_auditoria.usuario_id', 'left');

        if (($filtros['data_inicio'] ?? '') !== '') {
            $this->where('eventos_auditoria.created_at >=', $filtros['data_inicio'] . ' 00:00:00');
        }

        if (($filtros['data_fim'] ?? '') !== '') {
            $this->where('eventos_auditoria.created_at <=', $filtros['data_fim'] . ' 23:59:59.999999');
        }

        foreach (['modulo', 'acao', 'resultado', 'usuario_id'] as $campo) {
            if (($filtros[$campo] ?? '') !== '') {
                $this->where('eventos_auditoria.' . $campo, $filtros[$campo]);
            }
        }

        return $this->orderBy('eventos_auditoria.id', 'DESC');
    }

    /**
     * Valores que já aparecem na auditoria, para os campos de filtro.
     *
     * @return array{modulos: list<string>, acoes: list<string>, contas: list<array{id: string, username: string}>}
     */
    public function opcoesDeFiltro(): array
    {
        $distintos = fn (string $campo): array => array_column(
            $this->builder()->distinct()->select($campo)->orderBy($campo)->get()->getResultArray(),
            $campo
        );

        $contas = $this->db->table('users')
            ->select('users.id, users.username')
            ->join('eventos_auditoria', 'eventos_auditoria.usuario_id = users.id')
            ->distinct()
            ->orderBy('users.username')
            ->get()
            ->getResultArray();

        return ['modulos' => $distintos('modulo'), 'acoes' => $distintos('acao'), 'contas' => $contas];
    }
}

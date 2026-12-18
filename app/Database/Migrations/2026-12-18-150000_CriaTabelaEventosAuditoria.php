<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use Config\Database;
use RuntimeException;

/**
 * Auditoria só de inclusão, no formato do PlanIFica Hub, com os acréscimos deste sistema:
 * dispositivo, IP, agente, data e hora com microssegundos e encadeamento de hash.
 *
 * cadeias_auditoria guarda uma única linha com o último hash da cadeia. Ela é travada
 * (SELECT ... FOR UPDATE) a cada novo evento, para que dois eventos simultâneos não
 * apontem para o mesmo anterior.
 */
class CriaTabelaEventosAuditoria extends Migration
{
    private const HASH_INICIAL = '0000000000000000000000000000000000000000000000000000000000000000';

    public function up(): void
    {
        $this->forge->addField([
            'id'             => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'modulo'         => ['type' => 'VARCHAR', 'constraint' => 50],
            'usuario_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            // Sem chave estrangeira por enquanto: a tabela de dispositivos chega na fase 4.
            'dispositivo_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'acao'           => ['type' => 'VARCHAR', 'constraint' => 50],
            'entidade_tipo'  => ['type' => 'VARCHAR', 'constraint' => 50],
            'entidade_id'    => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'descricao'      => ['type' => 'TEXT'],
            'resultado'      => ['type' => 'VARCHAR', 'constraint' => 20],
            'ip'             => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
            'agente'         => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at'     => ['type' => 'DATETIME', 'constraint' => 6],
            'hash_anterior'  => ['type' => 'CHAR', 'constraint' => 64],
            'hash'           => ['type' => 'CHAR', 'constraint' => 64],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('hash');
        $this->forge->addKey('created_at');
        $this->forge->addKey(['modulo', 'acao']);
        $this->forge->addKey(['entidade_tipo', 'entidade_id']);
        // Eventos automáticos têm usuario_id nulo; os de pessoas preservam o vínculo histórico.
        $this->forge->addForeignKey('usuario_id', 'users', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('eventos_auditoria');

        $this->forge->addField([
            'id'          => ['type' => 'TINYINT', 'unsigned' => true],
            'ultimo_hash' => ['type' => 'CHAR', 'constraint' => 64],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->createTable('cadeias_auditoria');

        $this->db->table('cadeias_auditoria')->insert(['id' => 1, 'ultimo_hash' => self::HASH_INICIAL]);
    }

    public function down(): void
    {
        // Fora dos testes, não desfaz se já houver eventos: a auditoria não pode sumir por engano.
        $temEventos = Database::connect($this->DBGroup)->tableExists('eventos_auditoria')
            && $this->db->table('eventos_auditoria')->countAllResults() > 0;

        if ($temEventos && ENVIRONMENT !== 'testing') {
            throw new RuntimeException('Reversão bloqueada: existem eventos de auditoria registrados.');
        }

        $this->forge->dropTable('cadeias_auditoria', true);
        $this->forge->dropTable('eventos_auditoria', true);
    }
}

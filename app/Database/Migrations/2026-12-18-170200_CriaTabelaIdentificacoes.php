<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Cada tentativa de identificação facial: o resultado, as similaridades, a regra aplicada
 * (limiar e margem) e os tempos. A imagem da tentativa nunca é guardada.
 */
class CriaTabelaIdentificacoes extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'                   => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'ocorrido_em'          => ['type' => 'DATETIME', 'constraint' => 3],
            'usuario_id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            // Sem chave estrangeira por enquanto: a tabela de dispositivos chega na fase 4.
            'dispositivo_id'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'origem'               => ['type' => 'VARCHAR', 'constraint' => 20],
            'pessoa_sugerida_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'similaridade'         => ['type' => 'DECIMAL', 'constraint' => '5,4', 'null' => true],
            'similaridade_segunda' => ['type' => 'DECIMAL', 'constraint' => '5,4', 'null' => true],
            // A regra usada na decisão; no laboratório ela é ajustável, e a calibração precisa dela.
            'limiar'               => ['type' => 'DECIMAL', 'constraint' => '5,4'],
            'margem'               => ['type' => 'DECIMAL', 'constraint' => '5,4'],
            'decisao'              => ['type' => 'VARCHAR', 'constraint' => 20],
            'tempos'               => ['type' => 'JSON'],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey('ocorrido_em');
        $this->forge->addKey(['decisao', 'ocorrido_em']);
        $this->forge->addForeignKey('usuario_id', 'users', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('pessoa_sugerida_id', 'pessoas', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('identificacoes');
    }

    public function down(): void
    {
        $this->forge->dropTable('identificacoes', true);
    }
}

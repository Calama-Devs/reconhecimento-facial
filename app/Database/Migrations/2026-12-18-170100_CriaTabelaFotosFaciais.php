<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Fotos de rosto e seus vetores. O arquivo fica em writable/fotos/, criptografado com FOTOS_CHAVE.
 *
 * Sem exclusão lógica: a LGPD exige apagar de fato a foto e o vetor. A chave estrangeira impede
 * apagar a pessoa sem antes apagar as fotos (e os arquivos) pelo serviço.
 */
class CriaTabelaFotosFaciais extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'pessoa_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'arquivo'     => ['type' => 'VARCHAR', 'constraint' => 100],
            'hash_sha256' => ['type' => 'CHAR', 'constraint' => 64],
            'origem'      => ['type' => 'VARCHAR', 'constraint' => 20],
            'qualidade'   => ['type' => 'JSON'],
            'modelo'      => ['type' => 'VARCHAR', 'constraint' => 50],
            'vetor'       => ['type' => 'BLOB'],
            'ativa'       => ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'default' => 1],
            'created_by'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'  => ['type' => 'DATETIME', 'null' => true],
            'updated_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('arquivo');
        $this->forge->addKey(['pessoa_id', 'ativa']);
        $this->forge->addKey('hash_sha256');
        $this->forge->addForeignKey('pessoa_id', 'pessoas', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('created_by', 'users', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('fotos_faciais');
    }

    public function down(): void
    {
        $this->forge->dropTable('fotos_faciais', true);
    }
}

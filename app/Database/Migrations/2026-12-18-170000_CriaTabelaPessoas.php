<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Pessoas do campus: alunos (chave: matrícula do RIF), servidores (chave: SIAPE) e visitantes.
 * Exclusão lógica; as fotos e os vetores da pessoa são apagados de fato antes (LGPD).
 */
class CriaTabelaPessoas extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'               => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tipo'             => ['type' => 'VARCHAR', 'constraint' => 20],
            'nome'             => ['type' => 'VARCHAR', 'constraint' => 150],
            'matricula'        => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
            'siape'            => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            // Documento do visitante: formato ainda a definir com a recepção.
            'documento'        => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
            'situacao'         => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'ativa'],
            'validade_ate'     => ['type' => 'DATE', 'null' => true],
            'ultimo_acesso_em' => ['type' => 'DATETIME', 'null' => true],
            'created_by'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'updated_by'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'       => ['type' => 'DATETIME', 'null' => true],
            'updated_at'       => ['type' => 'DATETIME', 'null' => true],
            'deleted_at'       => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        // Mesmo excluída, a pessoa segura a matrícula ou o SIAPE: quem volta é reativado, não duplicado.
        $this->forge->addUniqueKey('matricula');
        $this->forge->addUniqueKey('siape');
        $this->forge->addKey('nome');
        $this->forge->addKey(['tipo', 'situacao']);
        $this->forge->addForeignKey('created_by', 'users', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('updated_by', 'users', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('pessoas');
    }

    public function down(): void
    {
        $this->forge->dropTable('pessoas', true);
    }
}

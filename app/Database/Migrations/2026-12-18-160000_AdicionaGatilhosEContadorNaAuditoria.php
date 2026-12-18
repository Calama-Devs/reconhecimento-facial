<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Migration;
use LogicException;

/**
 * Proteções da auditoria no próprio banco (decidido em 18/12/2026, no lugar de GRANT por tabela,
 * que o CloudPanel não permite):
 *
 * - eventos_auditoria: gatilhos recusam UPDATE e DELETE, venham de onde vierem;
 * - cadeias_auditoria: guarda também a quantidade de eventos; a ponta só avança um evento por
 *   vez e para o hash do último evento gravado, e a linha não pode ser apagada nem duplicada.
 *
 * Os gatilhos são só do MySQL. No SQLite (usado pelo PHPStan para ler a estrutura) são pulados.
 */
class AdicionaGatilhosEContadorNaAuditoria extends Migration
{
    public function up(): void
    {
        // No MySQL, DDL não volta atrás em transação: se uma execução anterior parou no meio,
        // a coluna pode já existir.
        if (! $this->banco()->fieldExists('quantidade', 'cadeias_auditoria')) {
            $this->forge->addColumn('cadeias_auditoria', [
                'quantidade' => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0, 'after' => 'ultimo_hash'],
            ]);
        }

        $banco = $this->banco();
        $banco->table('cadeias_auditoria')
            ->where('id', 1)
            ->update(['quantidade' => $banco->table('eventos_auditoria')->countAllResults()]);

        if ($this->banco()->DBDriver !== 'MySQLi') {
            return;
        }

        foreach ($this->gatilhos() as $nome => $sql) {
            $this->db->query('DROP TRIGGER IF EXISTS ' . $nome);
            $this->db->query($sql);
        }
    }

    public function down(): void
    {
        if ($this->banco()->DBDriver === 'MySQLi') {
            foreach (array_keys($this->gatilhos()) as $nome) {
                $this->db->query('DROP TRIGGER IF EXISTS ' . $nome);
            }
        }

        $this->forge->dropColumn('cadeias_auditoria', 'quantidade');
    }

    /**
     * A conexão desta migration (a de testes, a do PHPStan ou a padrão), com o tipo concreto.
     */
    private function banco(): BaseConnection
    {
        if (! $this->db instanceof BaseConnection) {
            throw new LogicException('Conexão de banco inesperada na migration.');
        }

        return $this->db;
    }

    /**
     * @return array<string, string> Nome do gatilho => SQL de criação.
     */
    private function gatilhos(): array
    {
        $eventos = $this->banco()->prefixTable('eventos_auditoria');
        $cadeias = $this->banco()->prefixTable('cadeias_auditoria');
        $recusar = static fn (string $texto): string => "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$texto}'";

        return [
            "{$eventos}_impede_alteracao" => "CREATE TRIGGER {$eventos}_impede_alteracao BEFORE UPDATE ON {$eventos} "
                . 'FOR EACH ROW ' . $recusar('Eventos de auditoria nao podem ser alterados.'),

            "{$eventos}_impede_exclusao" => "CREATE TRIGGER {$eventos}_impede_exclusao BEFORE DELETE ON {$eventos} "
                . 'FOR EACH ROW ' . $recusar('Eventos de auditoria nao podem ser apagados.'),

            "{$cadeias}_impede_inclusao" => "CREATE TRIGGER {$cadeias}_impede_inclusao BEFORE INSERT ON {$cadeias} "
                . 'FOR EACH ROW ' . $recusar('A ponta da cadeia de auditoria e unica.'),

            "{$cadeias}_impede_exclusao" => "CREATE TRIGGER {$cadeias}_impede_exclusao BEFORE DELETE ON {$cadeias} "
                . 'FOR EACH ROW ' . $recusar('A ponta da cadeia de auditoria nao pode ser apagada.'),

            "{$cadeias}_confere_avanco" => "CREATE TRIGGER {$cadeias}_confere_avanco BEFORE UPDATE ON {$cadeias} "
                . 'FOR EACH ROW BEGIN '
                . 'IF NEW.id <> OLD.id OR NEW.quantidade <> OLD.quantidade + 1 '
                . "OR NOT (NEW.ultimo_hash <=> (SELECT hash FROM {$eventos} ORDER BY id DESC LIMIT 1)) THEN "
                . $recusar('A ponta da cadeia de auditoria so avanca para o ultimo evento gravado.') . '; '
                . 'END IF; END',
        ];
    }
}

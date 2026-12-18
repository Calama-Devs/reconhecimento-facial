<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;
use RuntimeException;

/**
 * Ponta da cadeia de hash da auditoria (uma única linha, id = 1).
 */
final class CadeiaAuditoriaModel extends Model
{
    private const ID_UNICO = 1;

    protected $table          = 'cadeias_auditoria';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useSoftDeletes = false;
    protected $allowedFields  = ['ultimo_hash'];
    protected $useTimestamps  = false;

    /**
     * Lê o último hash e trava a linha até o fim da transação, para que eventos
     * simultâneos entrem na cadeia um depois do outro.
     */
    public function travarUltimoHash(): string
    {
        $sql   = 'SELECT ultimo_hash FROM ' . $this->db->prefixTable($this->table) . ' WHERE id = ? FOR UPDATE';
        $linha = $this->db->query($sql, [self::ID_UNICO])->getRowArray();

        if ($linha === null) {
            throw new RuntimeException('A ponta da cadeia de auditoria não existe.');
        }

        return (string) $linha['ultimo_hash'];
    }

    public function lerUltimoHash(): ?string
    {
        $linha = $this->find(self::ID_UNICO);

        return $linha === null ? null : (string) $linha['ultimo_hash'];
    }

    public function gravarUltimoHash(string $hash): void
    {
        if (! $this->update(self::ID_UNICO, ['ultimo_hash' => $hash])) {
            throw new RuntimeException('A ponta da cadeia de auditoria não foi atualizada.');
        }
    }
}

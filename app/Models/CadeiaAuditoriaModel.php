<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;
use RuntimeException;

/**
 * Ponta da cadeia de hash da auditoria (uma única linha, id = 1): o último hash e quantos
 * eventos existem. No banco, um gatilho só deixa a ponta avançar um evento por vez e para
 * o hash do último evento gravado.
 */
final class CadeiaAuditoriaModel extends Model
{
    private const ID_UNICO = 1;

    protected $table          = 'cadeias_auditoria';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useSoftDeletes = false;
    protected $allowedFields  = ['ultimo_hash', 'quantidade'];
    protected $useTimestamps  = false;

    /**
     * Lê a ponta e trava a linha até o fim da transação, para que eventos simultâneos
     * entrem na cadeia um depois do outro.
     *
     * @return array{ultimo_hash: string, quantidade: int}
     */
    public function travarPonta(): array
    {
        $tabela = $this->db->prefixTable($this->table);
        $sql    = 'SELECT ultimo_hash, quantidade FROM ' . $tabela . ' WHERE id = ? FOR UPDATE';
        $linha  = $this->db->query($sql, [self::ID_UNICO])->getRowArray();

        if ($linha === null) {
            throw new RuntimeException('A ponta da cadeia de auditoria não existe.');
        }

        return $this->formatar($linha);
    }

    /**
     * @return array{ultimo_hash: string, quantidade: int}|null
     */
    public function lerPonta(): ?array
    {
        $linha = $this->find(self::ID_UNICO);

        return $linha === null ? null : $this->formatar($linha);
    }

    public function avancarPonta(string $hash, int $quantidade): void
    {
        if (! $this->update(self::ID_UNICO, ['ultimo_hash' => $hash, 'quantidade' => $quantidade])) {
            throw new RuntimeException('A ponta da cadeia de auditoria não foi atualizada.');
        }
    }

    /**
     * @param array<string, mixed> $linha
     *
     * @return array{ultimo_hash: string, quantidade: int}
     */
    private function formatar(array $linha): array
    {
        return ['ultimo_hash' => (string) $linha['ultimo_hash'], 'quantidade' => (int) $linha['quantidade']];
    }
}

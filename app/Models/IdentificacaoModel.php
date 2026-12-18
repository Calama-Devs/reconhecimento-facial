<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/**
 * Tentativas de identificação facial. Só o resultado e as medidas; nunca a imagem.
 */
final class IdentificacaoModel extends Model
{
    protected $table            = 'identificacoes';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'ocorrido_em',
        'usuario_id',
        'dispositivo_id',
        'origem',
        'pessoa_sugerida_id',
        'similaridade',
        'similaridade_segunda',
        'limiar',
        'margem',
        'decisao',
        'tempos',
    ];

    // ocorrido_em vem pronto do Service, com milissegundos.
    protected $useTimestamps = false;
}

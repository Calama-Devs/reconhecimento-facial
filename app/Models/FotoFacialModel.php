<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

/**
 * Fotos de rosto e vetores. Sem exclusão lógica: a LGPD exige apagar de fato.
 */
final class FotoFacialModel extends Model
{
    public const ORIGENS = [
        'webcam'  => 'Webcam',
        'celular' => 'Celular',
        'idface'  => 'Leitor iDFace',
    ];

    protected $table            = 'fotos_faciais';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'pessoa_id',
        'arquivo',
        'hash_sha256',
        'origem',
        'qualidade',
        'modelo',
        'vetor',
        'ativa',
        'created_by',
    ];
    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
}

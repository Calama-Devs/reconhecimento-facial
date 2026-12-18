<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Fotos de rosto: gravadas em writable/fotos/, criptografadas com FOTOS_CHAVE do .env
 * (64 caracteres hexadecimais, separada de encryption.key).
 *
 * Perder a chave é perder todas as fotos; trocar a chave exige regravar todas.
 */
class Fotos extends BaseConfig
{
    public string $chave = '';

    public string $pasta = WRITEPATH . 'fotos';

    /** Tamanho máximo da imagem recebida, em bytes (o mesmo do serviço facial). */
    public int $tamanhoMaximo = 2 * 1024 * 1024;

    /** Menor lado aceito, em pixels: abaixo disso o rosto fica pequeno demais. */
    public int $ladoMinimo = 160;

    /** Maior lado aceito antes de decodificar, em pixels (evita imagem que estoura a memória). */
    public int $ladoMaximo = 4096;

    /** Maior lado da foto gravada; imagens maiores são reduzidas. */
    public int $ladoGravado = 1280;

    public int $qualidadeJpeg = 90;

    public function __construct()
    {
        parent::__construct();

        $chave = env('FOTOS_CHAVE');

        if (is_string($chave) && $chave !== '') {
            $this->chave = $chave;
        }
    }
}

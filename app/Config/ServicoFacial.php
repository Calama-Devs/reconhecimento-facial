<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Ligação com o serviço facial (Python, só em 127.0.0.1).
 *
 * No .env: servicofacial.endereco e servicofacial.chave. A chave é a mesma de
 * SERVICO_FACIAL_CHAVE no serviço e vai no cabeçalho X-Chave-Servico.
 */
class ServicoFacial extends BaseConfig
{
    public string $endereco = 'http://127.0.0.1:8765';

    public string $chave = '';

    /** Segundos para análise e identificação (meta do projeto: 2 s). */
    public float $tempoLimite = 2.0;

    /** Segundos para abrir a conexão; o serviço é local, então isso é curto. */
    public float $tempoLimiteConexao = 0.5;

    /** Segundos para trocar o índice inteiro, que pode levar milhares de vetores. */
    public float $tempoLimiteIndice = 10.0;
}

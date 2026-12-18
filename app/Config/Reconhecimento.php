<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Regra de decisão da identificação facial.
 *
 * Reconhece quando a melhor similaridade passa do limiar E supera a da segunda pessoa mais parecida
 * pela margem (evita confundir parentes e sósias). Valores iniciais, a calibrar no laboratório:
 * o limiar é a referência da OpenCV para o SFace na base LFW.
 */
class Reconhecimento extends BaseConfig
{
    public float $limiar = 0.363;

    public float $margem = 0.05;

    /** Quantas pessoas mais parecidas o motor devolve. */
    public int $candidatos = 3;

    /** De quantos em quantos segundos conferir se o índice do motor bate com o banco. */
    public int $conferenciaDoIndice = 60;

    /** Meta de desempenho: p95 do tempo de identificação no servidor, em milissegundos. */
    public float $metaServidorP95 = 300.0;
}

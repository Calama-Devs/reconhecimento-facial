<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Regra de decisão da identificação facial.
 *
 * Reconhece quando a melhor similaridade passa do limiar E supera a da segunda pessoa mais parecida
 * pela margem (evita confundir parentes e sósias). Valores iniciais, a calibrar no laboratório.
 *
 * O limiar de 0,50 saiu da busca entre 1.664 pessoas do LFW com o motor do sistema e margem 0,05:
 * aceita 0,9% de quem não tem cadastro e recusa 3,5% de quem tem. A referência da OpenCV (0,363)
 * vale para comparar duas fotos; na busca entre muitas pessoas ela aceitava 11% de quem não tem
 * cadastro.
 */
class Reconhecimento extends BaseConfig
{
    public float $limiar = 0.50;

    public float $margem = 0.05;

    /** Quantas pessoas mais parecidas o motor devolve. */
    public int $candidatos = 3;

    /** De quantos em quantos segundos conferir se o índice do motor bate com o banco. */
    public int $conferenciaDoIndice = 60;

    /** Meta de desempenho: p95 do tempo de identificação no servidor, em milissegundos. */
    public float $metaServidorP95 = 300.0;
}

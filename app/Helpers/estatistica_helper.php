<?php

declare(strict_types=1);

if (! function_exists('percentil')) {
    /**
     * Percentil pelo posto mais próximo: o menor valor que deixa pelo menos $percentual% da amostra
     * abaixo ou igual a ele. percentil([10, 20, 30, 40], 50) = 20; com lista vazia, 0.
     *
     * @param list<float|int> $valores
     */
    function percentil(array $valores, float $percentual): float
    {
        if ($valores === []) {
            return 0.0;
        }

        sort($valores);
        $posto = (int) ceil($percentual / 100 * count($valores));

        return (float) $valores[max(1, min($posto, count($valores))) - 1];
    }
}

if (! function_exists('resumir_tempos')) {
    /**
     * Mediana, p95, maior e média de uma lista de tempos, arredondados a 0,1.
     *
     * @param list<float|int> $valores
     *
     * @return array{p50: float, p95: float, maior: float, media: float}
     */
    function resumir_tempos(array $valores): array
    {
        return [
            'p50'   => round(percentil($valores, 50), 1),
            'p95'   => round(percentil($valores, 95), 1),
            'maior' => round($valores === [] ? 0.0 : (float) max($valores), 1),
            'media' => round($valores === [] ? 0.0 : array_sum($valores) / count($valores), 1),
        ];
    }
}

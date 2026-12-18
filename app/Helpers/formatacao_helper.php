<?php

declare(strict_types=1);

if (! function_exists('data_hora_br')) {
    /**
     * '2026-12-18 11:46:33.685094' => '18/12/2026 11:46:33'. Texto que não é data volta vazio.
     */
    function data_hora_br(?string $dataHora): string
    {
        if ($dataHora === null || $dataHora === '') {
            return '';
        }

        $data = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s.u', $dataHora)
            ?: DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $dataHora);

        return $data === false ? '' : $data->format('d/m/Y H:i:s');
    }
}

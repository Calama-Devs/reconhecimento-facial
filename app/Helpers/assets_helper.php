<?php

declare(strict_types=1);

if (! function_exists('asset_versionado')) {
    /**
     * URL de um arquivo de public/assets com ?v=<data de modificação>, para o navegador
     * buscar a versão nova depois de cada deploy.
     *
     * @param string $caminho Caminho dentro de public/assets, como 'css/custom.css'.
     */
    function asset_versionado(string $caminho): string
    {
        $caminho  = ltrim($caminho, '/');
        $arquivo  = FCPATH . 'assets/' . $caminho;
        $versao   = is_file($arquivo) ? (string) filemtime($arquivo) : '0';

        return base_url('assets/' . $caminho) . '?v=' . $versao;
    }
}

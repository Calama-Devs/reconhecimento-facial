<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Regras de qualidade para aceitar uma foto de rosto no cadastro.
 *
 * Valores iniciais, folgados, a recalibrar no laboratório com fotos reais do campus. As medidas
 * vêm do serviço facial (analise.py, medir_qualidade) e se referem à imagem já reduzida a 640 px.
 */
class CadastroRosto extends BaseConfig
{
    /** Fotos capturadas em cada cadastro. */
    public int $fotosPorCadastro = 3;

    /** Máximo de fotos ativas por pessoa. */
    public int $maximoFotosPorPessoa = 9;

    /** Menor lado da caixa do rosto, em pixels. */
    public int $tamanhoMinimoRosto = 80;

    /** Variância do laplaciano no recorte alinhado de 112 x 112. */
    public float $nitidezMinima = 40.0;

    /** Inclinação máxima da linha dos olhos, em graus. */
    public float $rotacaoMaxima = 15.0;

    /** Desvio máximo do nariz para os lados (0 = de frente). */
    public float $desvioHorizontalMaximo = 0.25;

    /** Faixa aceita da distância do nariz à linha dos olhos (de frente, perto de 0,5). */
    public float $desvioVerticalMinimo = 0.30;

    public float $desvioVerticalMaximo = 0.75;

    /** Confiança mínima do detector no rosto. */
    public float $confiancaMinima = 0.90;
}

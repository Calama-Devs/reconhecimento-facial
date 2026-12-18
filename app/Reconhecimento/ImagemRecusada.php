<?php

declare(strict_types=1);

namespace App\Reconhecimento;

use RuntimeException;

/**
 * O motor recusou a imagem (formato, tamanho, ilegível). A mensagem pode ir para a tela.
 */
final class ImagemRecusada extends RuntimeException
{
    public function __construct(public readonly string $codigo, string $mensagem, public readonly int $status)
    {
        parent::__construct($mensagem);
    }
}

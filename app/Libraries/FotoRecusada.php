<?php

declare(strict_types=1);

namespace App\Libraries;

use RuntimeException;

/**
 * Imagem recebida que não pode virar foto. A mensagem pode ir para a tela.
 */
final class FotoRecusada extends RuntimeException
{
    public function __construct(public readonly string $codigo, string $mensagem)
    {
        parent::__construct($mensagem);
    }
}

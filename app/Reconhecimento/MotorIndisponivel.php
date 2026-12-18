<?php

declare(strict_types=1);

namespace App\Reconhecimento;

use RuntimeException;

/**
 * O motor não respondeu a tempo, recusou a chave ou devolveu algo inesperado.
 * A mensagem é técnica (vai para o log); a tela mostra um texto próprio.
 */
final class MotorIndisponivel extends RuntimeException
{
}

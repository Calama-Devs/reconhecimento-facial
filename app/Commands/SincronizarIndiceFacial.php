<?php

declare(strict_types=1);

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * php spark facial:sincronizar [--forcar]
 *
 * Envia ao serviço facial os vetores das fotos ativas. Roda quando o serviço sobe (o serviço
 * começa com o índice vazio) e sai com código 1 se não conseguir, para o systemd e o deploy
 * perceberem.
 */
final class SincronizarIndiceFacial extends BaseCommand
{
    protected $group       = 'Facial';
    protected $name        = 'facial:sincronizar';
    protected $description = 'Envia ao serviço facial os vetores das fotos ativas, se o índice não bater com o banco.';
    protected $usage       = 'facial:sincronizar [--forcar]';
    protected $options     = ['--forcar' => 'Envia mesmo que o índice já esteja igual ao banco.'];

    /**
     * @param array<int|string, string|null> $params
     */
    public function run(array $params): int
    {
        $forcar    = array_key_exists('forcar', $params) || CLI::getOption('forcar') !== null;
        $resultado = service('indiceFacial')->sincronizar($forcar);

        if (! $resultado['sucesso']) {
            CLI::error($resultado['codigo'] . ': ' . $resultado['mensagem']);

            return EXIT_ERROR;
        }

        CLI::write(sprintf(
            '%s Vetores: %d. Pessoas: %d.',
            $resultado['mensagem'],
            $resultado['vetores'],
            $resultado['pessoas'],
        ), 'green');

        if ($resultado['outroModelo'] > 0) {
            $aviso = ' fotos são de outro modelo e precisam ser reprocessadas.';
            CLI::write($resultado['outroModelo'] . $aviso, 'yellow');
        }

        if ($resultado['invalidos'] > 0) {
            CLI::write($resultado['invalidos'] . ' fotos têm vetor inválido e ficaram de fora.', 'yellow');
        }

        return EXIT_SUCCESS;
    }
}

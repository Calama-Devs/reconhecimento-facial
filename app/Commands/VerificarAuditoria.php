<?php

declare(strict_types=1);

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * php spark auditoria:verificar
 *
 * Confere a cadeia de hash da auditoria. Sai com código 1 se encontrar adulteração,
 * para poder rodar em agendamentos e no deploy.
 */
final class VerificarAuditoria extends BaseCommand
{
    protected $group       = 'Auditoria';
    protected $name        = 'auditoria:verificar';
    protected $description = 'Confere se a cadeia de hash da auditoria está íntegra.';
    protected $usage       = 'auditoria:verificar';

    /**
     * @param array<int|string, string|null> $params
     */
    public function run(array $params): int
    {
        $resultado = service('auditoria')->verificarCadeia();

        if ($resultado['sucesso']) {
            CLI::write($resultado['mensagem'] . ' Eventos conferidos: ' . $resultado['eventos'] . '.', 'green');

            return EXIT_SUCCESS;
        }

        CLI::error($resultado['codigo'] . ': ' . $resultado['mensagem']);
        CLI::error('Eventos íntegros antes do problema: ' . $resultado['eventos'] . '.');

        if ($resultado['evento_id'] !== null) {
            CLI::error('Evento onde a cadeia quebrou: id ' . $resultado['evento_id'] . '.');
        }

        return EXIT_ERROR;
    }
}

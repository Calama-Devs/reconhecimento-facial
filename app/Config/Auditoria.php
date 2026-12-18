<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Configuração da auditoria.
 *
 * A chave (auditoria.chave no .env, 64 caracteres hexadecimais) entra no hash de cada evento
 * (HMAC-SHA256). Sem ela, quem tiver acesso só ao banco não consegue refazer a cadeia para
 * esconder uma alteração. Fica separada de encryption.key e não pode ser trocada depois que
 * houver eventos: a verificação da cadeia antiga passaria a falhar.
 */
class Auditoria extends BaseConfig
{
    public string $chave = '';
}

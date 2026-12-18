#!/usr/bin/env bash
# Preenche o índice do serviço facial assim que ele sobe (ele começa vazio).
# Espera o serviço carregar os modelos: tenta por até 60 segundos.
set -uo pipefail

RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
PHP="${PHP_BIN:-php8.5}"

for tentativa in $(seq 1 30); do
    if "$PHP" "$RAIZ/spark" facial:sincronizar; then
        exit 0
    fi

    sleep 2
done

echo "O índice não foi preenchido depois de $tentativa tentativas." >&2
exit 1

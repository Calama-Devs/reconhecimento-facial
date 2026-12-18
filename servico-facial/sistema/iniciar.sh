#!/usr/bin/env bash
# Sobe o serviço facial (chamado pela unidade do systemd).
#
# A chave vem do .env do sistema (servicofacial.chave), a mesma que o PHP usa: um lugar só para
# guardá-la. O serviço ouve só em 127.0.0.1 e não grava imagens nem o log de cada requisição.
set -euo pipefail

PASTA_SERVICO="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
ENV_SISTEMA="$PASTA_SERVICO/../.env"

ler_env() {
    grep -E "^[[:space:]]*$1[[:space:]]*=" "$ENV_SISTEMA" | tail -n 1 \
        | sed -E "s/^[^=]*=[[:space:]]*//; s/[[:space:]]*$//; s/^['\"]//; s/['\"]$//"
}

SERVICO_FACIAL_CHAVE="$(ler_env 'servicofacial\.chave')"
export SERVICO_FACIAL_CHAVE
export OPENCV_LOG_LEVEL=ERROR
export PYTHONUNBUFFERED=1

cd "$PASTA_SERVICO"
exec "$PASTA_SERVICO/.venv/bin/python" -m uvicorn principal:app \
    --host 127.0.0.1 --port 8765 --workers 1 --no-access-log

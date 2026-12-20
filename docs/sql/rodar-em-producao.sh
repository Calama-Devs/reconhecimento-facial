#!/usr/bin/env bash
# Roda um arquivo .sql de leitura no banco de produção, a partir da máquina de quem desenvolve.
#
#   bash docs/sql/rodar-em-producao.sh docs/sql/calibragem.sql
#
# As credenciais do banco são lidas no .env do servidor e nunca aparecem na tela nem saem dele.
# Use só para consultas: o arquivo não deve alterar tabelas (a auditoria recusa, e as demais
# mudanças de banco são feitas por migration).
set -euo pipefail

ARQUIVO="${1:?Informe o arquivo .sql}"
SERVIDOR="${RF_SERVIDOR:-ifrocalama-rf@103.14.27.75}"
CHAVE="${RF_CHAVE_SSH:-$HOME/.ssh/id_ed25519_deploy_reconhecimento_facial}"

read -r -d '' REMOTO <<'SCRIPT' || true
cd ~/htdocs/rf.ifrocalama.com
v() {
    grep -E "^[[:space:]]*database\.default\.$1[[:space:]]*=" .env | tail -n 1 \
        | sed -E "s/^[^=]*=[[:space:]]*//; s/[[:space:]]*$//; s/^['\"]//; s/['\"]$//"
}
mysql --defaults-extra-file=<(printf '[client]\nhost=%s\nuser=%s\npassword=%s\n' \
        "$(v hostname)" "$(v username)" "$(v password)") \
    -t --default-character-set=utf8mb4 "$(v database)"
SCRIPT

ssh -i "$CHAVE" -o BatchMode=yes "$SERVIDOR" \
    "bash -c \"\$(echo $(printf '%s' "$REMOTO" | base64 -w0) | base64 -d)\"" < "$ARQUIVO"

#!/usr/bin/env bash
# Instala ou atualiza o serviço facial no servidor e o reinicia com o índice preenchido.
#
# Roda a cada deploy (GitHub Actions, por SSH, com o usuário do site) e pode rodar à mão.
# Pré-requisitos, uma vez só, como root (ver "Serviço facial" em docs/deploy.md):
#   apt-get install -y python3.12-venv && loginctl enable-linger <usuário do site>
set -euo pipefail

PASTA_SERVICO="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
RAIZ="$(cd "$PASTA_SERVICO/.." && pwd)"
PHP="${PHP_BIN:-php8.5}"
UNIDADE="servico-facial-rf.service"

# systemctl --user por SSH precisa saber onde está o gerenciador do usuário.
export XDG_RUNTIME_DIR="${XDG_RUNTIME_DIR:-/run/user/$(id -u)}"

cd "$PASTA_SERVICO"

if [ ! -x .venv/bin/python ]; then
    echo "Criando o ambiente Python..."
    python3 -m venv .venv
fi

# Só reinstala as dependências quando o requirements.txt muda.
REQUISITOS="$(sha256sum requirements.txt | cut -d ' ' -f 1)"

if [ "$(cat .venv/requisitos.sha256 2>/dev/null || true)" != "$REQUISITOS" ]; then
    echo "Instalando as dependências do serviço facial..."
    .venv/bin/python -m pip install --quiet --disable-pip-version-check --require-virtualenv -r requirements.txt
    echo "$REQUISITOS" > .venv/requisitos.sha256
fi

# Modelos e imagem de teste, conferidos pelo SHA-256; os que já estão certos não são baixados de novo.
.venv/bin/python baixar_modelos.py --imagens-de-teste

install -d -m 700 "$HOME/.config/systemd/user"
install -m 600 "sistema/$UNIDADE" "$HOME/.config/systemd/user/$UNIDADE"
systemctl --user daemon-reload
systemctl --user enable --quiet "$UNIDADE"

echo "Reiniciando o serviço facial..."
systemctl --user restart "$UNIDADE"
systemctl --user is-active --quiet "$UNIDADE"

# O ExecStartPost já sincronizou; aqui a conferência falha o deploy se o índice não bater.
"$PHP" "$RAIZ/spark" facial:sincronizar

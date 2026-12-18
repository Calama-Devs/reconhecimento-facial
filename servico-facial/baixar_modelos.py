"""Baixa os modelos do OpenCV Zoo para a pasta modelos/ e confere o SHA-256.

Uso: python baixar_modelos.py
Um arquivo que já existe com o hash certo não é baixado de novo. Hash diferente: erro e nada é gravado.
"""

from __future__ import annotations

import shutil
import sys
import urllib.request
from pathlib import Path

from configuracao import PASTA_DO_SERVICO
from modelos_faciais import MODELOS, ArquivoModelo, sha256_do_arquivo

PASTA_MODELOS = PASTA_DO_SERVICO / "modelos"
TEMPO_LIMITE = 120


def baixar(modelo: ArquivoModelo, pasta: Path) -> str:
    destino = pasta / modelo.arquivo

    if destino.is_file() and sha256_do_arquivo(destino) == modelo.sha256:
        return "já estava baixado"

    parcial = destino.with_suffix(".parcial")

    try:
        with urllib.request.urlopen(modelo.url, timeout=TEMPO_LIMITE) as resposta:
            with parcial.open("wb") as saida:
                shutil.copyfileobj(resposta, saida)

        if parcial.stat().st_size != modelo.tamanho or sha256_do_arquivo(parcial) != modelo.sha256:
            raise ValueError(f"O arquivo baixado de {modelo.nome} não confere com o hash publicado.")

        parcial.replace(destino)
    finally:
        parcial.unlink(missing_ok=True)

    return "baixado e conferido"


def main() -> int:
    PASTA_MODELOS.mkdir(exist_ok=True)

    for modelo in MODELOS:
        try:
            print(f"{modelo.nome}: {baixar(modelo, PASTA_MODELOS)}")
        except (OSError, ValueError) as erro:
            print(f"{modelo.nome}: falhou ({erro})", file=sys.stderr)
            return 1

    return 0


if __name__ == "__main__":
    sys.exit(main())

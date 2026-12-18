"""Baixa os modelos do OpenCV Zoo para a pasta modelos/ e confere o SHA-256.

Uso: python baixar_modelos.py [--imagens-de-teste]
Um arquivo que já existe com o hash certo não é baixado de novo. Hash diferente: erro e nada é gravado.

--imagens-de-teste baixa também a imagem usada pelo pytest para a pasta testes/imagens/ (fora do Git):
a foto da astronauta Eileen Collins, da NASA, de domínio público, a mesma de exemplo do scikit-image.
"""

from __future__ import annotations

import shutil
import sys
import urllib.request
from pathlib import Path

from configuracao import PASTA_DO_SERVICO
from modelos_faciais import MODELOS, ArquivoVerificado, sha256_do_arquivo

PASTA_MODELOS = PASTA_DO_SERVICO / "modelos"
PASTA_IMAGENS_DE_TESTE = PASTA_DO_SERVICO / "testes" / "imagens"
TEMPO_LIMITE = 120

IMAGEM_DE_TESTE = ArquivoVerificado(
    nome="Imagem de teste (NASA, domínio público)",
    arquivo="astronauta.png",
    url="https://raw.githubusercontent.com/scikit-image/scikit-image/v0.24.0/skimage/data/astronaut.png",
    sha256="88431cd9653ccd539741b555fb0a46b61558b301d4110412b5bc28b5e3ea6cb5",
    tamanho=791_555,
)


def baixar(modelo: ArquivoVerificado, pasta: Path) -> str:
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
    arquivos = [(modelo, PASTA_MODELOS) for modelo in MODELOS]

    if "--imagens-de-teste" in sys.argv[1:]:
        arquivos.append((IMAGEM_DE_TESTE, PASTA_IMAGENS_DE_TESTE))

    for modelo, pasta in arquivos:
        pasta.mkdir(parents=True, exist_ok=True)

        try:
            print(f"{modelo.nome}: {baixar(modelo, pasta)}")
        except (OSError, ValueError) as erro:
            print(f"{modelo.nome}: falhou ({erro})", file=sys.stderr)
            return 1

    return 0


if __name__ == "__main__":
    sys.exit(main())

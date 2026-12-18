"""Configuração do serviço facial, lida das variáveis de ambiente.

Em produção as variáveis vêm do arquivo de ambiente da unidade do systemd; no Laragon, do terminal.
"""

from __future__ import annotations

import os
from dataclasses import dataclass
from pathlib import Path

PASTA_DO_SERVICO = Path(__file__).resolve().parent
TAMANHO_MINIMO_CHAVE = 32
TAMANHO_MAXIMO_PADRAO = 2 * 1024 * 1024
LADO_MAXIMO_IMAGEM = 4096

# Teto de pixels na decodificação: uma imagem pequena em bytes não pode ocupar memória sem limite.
os.environ.setdefault("OPENCV_IO_MAX_IMAGE_PIXELS", str(LADO_MAXIMO_IMAGEM * LADO_MAXIMO_IMAGEM))


@dataclass(frozen=True)
class Configuracao:
    chave: str
    tamanho_maximo_imagem: int
    pasta_modelos: Path


def carregar_configuracao() -> Configuracao:
    """Lê e confere a configuração. Sem chave forte o serviço não sobe."""
    chave = os.environ.get("SERVICO_FACIAL_CHAVE", "")

    if len(chave) < TAMANHO_MINIMO_CHAVE:
        raise RuntimeError(
            f"Defina SERVICO_FACIAL_CHAVE com pelo menos {TAMANHO_MINIMO_CHAVE} caracteres."
        )

    return Configuracao(
        chave=chave,
        tamanho_maximo_imagem=int(
            os.environ.get("SERVICO_FACIAL_TAMANHO_MAXIMO", TAMANHO_MAXIMO_PADRAO)
        ),
        pasta_modelos=Path(
            os.environ.get("SERVICO_FACIAL_PASTA_MODELOS", PASTA_DO_SERVICO / "modelos")
        ),
    )

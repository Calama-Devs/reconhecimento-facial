"""Serviço facial do Sistema de Acesso.

Escuta só em 127.0.0.1 e atende apenas o app web, que manda o cabeçalho X-Chave-Servico.
Não guarda imagens e não as grava em log. Rodar com:

    uvicorn principal:app --host 127.0.0.1 --port 8765
"""

from __future__ import annotations

from collections.abc import AsyncIterator
from contextlib import asynccontextmanager

from fastapi import Depends, FastAPI, Request

from configuracao import carregar_configuracao
from modelos_faciais import DETECCAO, RECONHECIMENTO, MotorFacial
from seguranca import exigir_chave


@asynccontextmanager
async def ciclo_de_vida(aplicacao: FastAPI) -> AsyncIterator[None]:
    """Lê a configuração e carrega os modelos uma única vez, antes de atender."""
    configuracao = carregar_configuracao()
    aplicacao.state.configuracao = configuracao
    aplicacao.state.motor = MotorFacial(configuracao.pasta_modelos)
    yield


app = FastAPI(
    title="Serviço facial",
    docs_url=None,
    redoc_url=None,
    openapi_url=None,
    lifespan=ciclo_de_vida,
    dependencies=[Depends(exigir_chave)],
)


@app.get("/saude")
def saude(request: Request) -> dict[str, object]:
    """Situação do serviço e modelos carregados."""
    return {
        "situacao": "ok",
        "modelos": {"deteccao": DETECCAO.nome, "reconhecimento": RECONHECIMENTO.nome},
    }

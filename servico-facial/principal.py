"""Serviço facial do Sistema de Acesso.

Escuta só em 127.0.0.1 e atende apenas o app web, que manda o cabeçalho X-Chave-Servico.
Não guarda imagens e não as grava em log. Rodar com:

    uvicorn principal:app --host 127.0.0.1 --port 8765
"""

from __future__ import annotations

from collections.abc import AsyncIterator
from contextlib import asynccontextmanager

from fastapi import Depends, FastAPI, Request
from fastapi.concurrency import run_in_threadpool
from fastapi.responses import JSONResponse

from analise import ImagemRecusada, analisar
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


@app.exception_handler(ImagemRecusada)
async def responder_imagem_recusada(_request: Request, erro: ImagemRecusada) -> JSONResponse:
    return JSONResponse(
        status_code=erro.status,
        content={"detail": {"codigo": erro.codigo, "mensagem": erro.mensagem}},
    )


async def ler_imagem(request: Request) -> bytes:
    """Corpo da requisição com a imagem (image/jpeg ou image/png), dentro do limite de tamanho."""
    limite: int = request.app.state.configuracao.tamanho_maximo_imagem
    tipo = request.headers.get("content-type", "").split(";")[0].strip().lower()

    if tipo not in ("image/jpeg", "image/png"):
        raise ImagemRecusada(415, "FORMATO_INVALIDO", "Envie uma imagem JPEG ou PNG.")

    declarado = request.headers.get("content-length", "")

    if declarado.isdigit() and int(declarado) > limite:
        raise ImagemRecusada(413, "IMAGEM_PESADA_DEMAIS", "A imagem passa do tamanho permitido.")

    conteudo = bytearray()

    async for parte in request.stream():
        conteudo.extend(parte)

        if len(conteudo) > limite:
            raise ImagemRecusada(413, "IMAGEM_PESADA_DEMAIS", "A imagem passa do tamanho permitido.")

    if not conteudo:
        raise ImagemRecusada(422, "IMAGEM_AUSENTE", "Nenhuma imagem foi enviada.")

    return bytes(conteudo)


@app.get("/saude")
def saude(request: Request) -> dict[str, object]:
    """Situação do serviço e modelos carregados."""
    return {
        "situacao": "ok",
        "modelos": {"deteccao": DETECCAO.nome, "reconhecimento": RECONHECIMENTO.nome},
    }


@app.post("/analisar")
async def analisar_imagem(request: Request) -> dict[str, object]:
    """Rostos encontrados, medidas de qualidade e vetor do maior rosto, com os tempos de cada etapa."""
    conteudo = await ler_imagem(request)

    return await run_in_threadpool(analisar, request.app.state.motor, conteudo)

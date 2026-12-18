"""Serviço facial do Sistema de Acesso.

Escuta só em 127.0.0.1 e atende apenas o app web, que manda o cabeçalho X-Chave-Servico.
Não guarda imagens e não as grava em log. Rodar com:

    uvicorn principal:app --host 127.0.0.1 --port 8765
"""

from __future__ import annotations

from collections.abc import AsyncIterator
from contextlib import asynccontextmanager

from fastapi import Depends, FastAPI, HTTPException, Query, Request
from fastapi.concurrency import run_in_threadpool
from fastapi.responses import JSONResponse
from pydantic import BaseModel, Field

from analise import ImagemRecusada, analisar, identificar
from configuracao import carregar_configuracao
from indice import Indice, VetorInvalido, decodificar_vetor
from modelos_faciais import DETECCAO, RECONHECIMENTO, MotorFacial
from seguranca import exigir_chave

MAXIMO_DE_CANDIDATOS = 10


class VetorDaFoto(BaseModel):
    foto_id: int = Field(gt=0)
    pessoa_id: int = Field(gt=0)
    modelo: str
    vetor: str


class PedidoDeVetores(BaseModel):
    vetores: list[VetorDaFoto]


class PedidoDeRemocao(BaseModel):
    pessoa_id: int | None = Field(default=None, gt=0)
    fotos: list[int] = Field(default_factory=list)


@asynccontextmanager
async def ciclo_de_vida(aplicacao: FastAPI) -> AsyncIterator[None]:
    """Lê a configuração e carrega os modelos uma única vez, antes de atender."""
    configuracao = carregar_configuracao()
    aplicacao.state.configuracao = configuracao
    aplicacao.state.motor = MotorFacial(configuracao.pasta_modelos)
    aplicacao.state.indice = Indice()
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
    """Situação do serviço, modelos carregados e quantidade e assinatura do índice."""
    return {
        "situacao": "ok",
        "modelos": {"deteccao": DETECCAO.nome, "reconhecimento": RECONHECIMENTO.nome},
        "indice": request.app.state.indice.situacao(),
    }


@app.post("/analisar")
async def analisar_imagem(request: Request) -> dict[str, object]:
    """Rostos encontrados, medidas de qualidade e vetor do maior rosto, com os tempos de cada etapa."""
    conteudo = await ler_imagem(request)

    return await run_in_threadpool(analisar, request.app.state.motor, conteudo)



@app.post("/identificar")
async def identificar_imagem(
    request: Request,
    quantidade: int = Query(default=3, ge=1, le=MAXIMO_DE_CANDIDATOS),
) -> dict[str, object]:
    """As pessoas mais parecidas com o maior rosto da imagem, com a similaridade de cada uma."""
    conteudo = await ler_imagem(request)

    return await run_in_threadpool(
        identificar, request.app.state.motor, request.app.state.indice, conteudo, quantidade
    )


def converter_vetores(pedido: PedidoDeVetores) -> list[tuple[int, int, object]]:
    """Confere o modelo e o formato de cada vetor antes de mexer no índice."""
    entradas = []

    for item in pedido.vetores:
        if item.modelo != RECONHECIMENTO.nome:
            raise HTTPException(
                status_code=422,
                detail={"codigo": "MODELO_DIFERENTE", "mensagem": f"Vetor da foto {item.foto_id} é de outro modelo."},
            )

        try:
            entradas.append((item.foto_id, item.pessoa_id, decodificar_vetor(item.vetor)))
        except VetorInvalido as erro:
            raise HTTPException(
                status_code=422,
                detail={"codigo": "VETOR_INVALIDO", "mensagem": f"Foto {item.foto_id}: {erro}"},
            ) from erro

    return entradas


def aplicar(request: Request, operacao: str, entradas: list[tuple[int, int, object]]) -> dict[str, object]:
    indice: Indice = request.app.state.indice

    try:
        getattr(indice, operacao)(entradas)
    except VetorInvalido as erro:
        raise HTTPException(status_code=422, detail={"codigo": "VETOR_INVALIDO", "mensagem": str(erro)}) from erro

    return indice.situacao()


@app.post("/indice/adicionar")
def adicionar_ao_indice(request: Request, pedido: PedidoDeVetores) -> dict[str, object]:
    """Inclui ou troca os vetores das fotos informadas."""
    return aplicar(request, "adicionar", converter_vetores(pedido))


@app.post("/indice/substituir")
def substituir_indice(request: Request, pedido: PedidoDeVetores) -> dict[str, object]:
    """Troca o índice inteiro de uma vez; usado pelo app ao subir o serviço ou ao achar diferença."""
    return aplicar(request, "substituir", converter_vetores(pedido))


@app.post("/indice/remover")
def remover_do_indice(request: Request, pedido: PedidoDeRemocao) -> dict[str, object]:
    """Retira as fotos de uma pessoa e/ou as fotos indicadas."""
    if pedido.pessoa_id is None and not pedido.fotos:
        raise HTTPException(
            status_code=422,
            detail={"codigo": "NADA_A_REMOVER", "mensagem": "Informe a pessoa ou as fotos."},
        )

    indice: Indice = request.app.state.indice
    removidos = indice.remover(pedido.pessoa_id, pedido.fotos)

    return {"removidos": removidos, **indice.situacao()}

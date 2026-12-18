"""Rotas /identificar e /indice/*: o caminho completo do cadastro à identificação."""

from __future__ import annotations

import base64
from pathlib import Path

import cv2
import numpy as np
import pytest
from fastapi.testclient import TestClient

IMAGEM_COM_ROSTO = Path(__file__).parent / "imagens" / "astronauta.png"
MODELO = "SFace 2021dec"


@pytest.fixture(scope="module")
def foto_jpeg() -> bytes:
    if not IMAGEM_COM_ROSTO.is_file():
        pytest.fail("Imagem de teste ausente. Rode: python baixar_modelos.py --imagens-de-teste")

    return cv2.imencode(".jpg", cv2.imread(str(IMAGEM_COM_ROSTO)))[1].tobytes()


def outro_vetor(semente: int) -> str:
    vetor = np.random.default_rng(semente).normal(size=128).astype("<f4")

    return base64.b64encode((vetor / np.linalg.norm(vetor)).astype("<f4").tobytes()).decode()


def cadastrar_astronauta(cliente: TestClient, cabecalhos: dict[str, str], foto_jpeg: bytes) -> None:
    analise = cliente.post(
        "/analisar", content=foto_jpeg, headers={**cabecalhos, "Content-Type": "image/jpeg"}
    ).json()

    resposta = cliente.post("/indice/substituir", headers=cabecalhos, json={"vetores": [
        {"foto_id": 70, "pessoa_id": 7, "modelo": MODELO, "vetor": analise["vetor"]},
        {"foto_id": 80, "pessoa_id": 8, "modelo": MODELO, "vetor": outro_vetor(1)},
        {"foto_id": 90, "pessoa_id": 9, "modelo": MODELO, "vetor": outro_vetor(2)},
    ]})

    assert resposta.status_code == 200
    assert resposta.json()["vetores"] == 3


def identificar(cliente: TestClient, cabecalhos: dict[str, str], conteudo: bytes, consulta: str = ""):
    return cliente.post(
        f"/identificar{consulta}", content=conteudo, headers={**cabecalhos, "Content-Type": "image/jpeg"}
    )


def test_identifica_a_pessoa_cadastrada(
    cliente: TestClient, cabecalhos: dict[str, str], foto_jpeg: bytes
) -> None:
    cadastrar_astronauta(cliente, cabecalhos, foto_jpeg)

    dados = identificar(cliente, cabecalhos, foto_jpeg).json()

    assert dados["rostos"] == 1
    assert len(dados["candidatos"]) == 3
    assert dados["candidatos"][0]["pessoa_id"] == 7
    assert dados["candidatos"][0]["foto_id"] == 70
    assert dados["candidatos"][0]["similaridade"] > 0.99
    assert dados["candidatos"][1]["similaridade"] < 0.363
    assert "busca" in dados["tempos"]


def test_quantidade_limita_os_candidatos(
    cliente: TestClient, cabecalhos: dict[str, str], foto_jpeg: bytes
) -> None:
    cadastrar_astronauta(cliente, cabecalhos, foto_jpeg)

    assert len(identificar(cliente, cabecalhos, foto_jpeg, "?quantidade=1").json()["candidatos"]) == 1
    assert identificar(cliente, cabecalhos, foto_jpeg, "?quantidade=0").status_code == 422
    assert identificar(cliente, cabecalhos, foto_jpeg, "?quantidade=11").status_code == 422


def test_indice_vazio_identifica_sem_candidatos(
    cliente: TestClient, cabecalhos: dict[str, str], foto_jpeg: bytes
) -> None:
    dados = identificar(cliente, cabecalhos, foto_jpeg).json()

    assert dados["rostos"] == 1
    assert dados["candidatos"] == []


def test_imagem_sem_rosto_nao_busca(cliente: TestClient, cabecalhos: dict[str, str]) -> None:
    parede = cv2.imencode(".jpg", np.full((200, 200, 3), 90, dtype=np.uint8))[1].tobytes()

    dados = identificar(cliente, cabecalhos, parede).json()

    assert dados["rostos"] == 0
    assert dados["candidatos"] == []
    assert "busca" not in dados["tempos"]


def test_remover_tira_a_pessoa_da_identificacao(
    cliente: TestClient, cabecalhos: dict[str, str], foto_jpeg: bytes
) -> None:
    cadastrar_astronauta(cliente, cabecalhos, foto_jpeg)

    resposta = cliente.post("/indice/remover", headers=cabecalhos, json={"pessoa_id": 7})

    assert resposta.json()["removidos"] == 1
    assert resposta.json()["vetores"] == 2
    candidatos = identificar(cliente, cabecalhos, foto_jpeg).json()["candidatos"]
    assert 7 not in [candidato["pessoa_id"] for candidato in candidatos]


def test_adicionar_e_a_saude_mostram_o_indice(cliente: TestClient, cabecalhos: dict[str, str]) -> None:
    resposta = cliente.post("/indice/adicionar", headers=cabecalhos, json={"vetores": [
        {"foto_id": 5, "pessoa_id": 1, "modelo": MODELO, "vetor": outro_vetor(3)},
    ]})

    assert resposta.status_code == 200
    assert cliente.get("/saude", headers=cabecalhos).json()["indice"]["vetores"] == 1


def test_remover_sem_alvo_e_recusado(cliente: TestClient, cabecalhos: dict[str, str]) -> None:
    resposta = cliente.post("/indice/remover", headers=cabecalhos, json={})

    assert resposta.status_code == 422
    assert resposta.json()["detail"]["codigo"] == "NADA_A_REMOVER"


@pytest.mark.parametrize(
    ("item", "codigo"),
    [
        ({"modelo": "Outro modelo", "vetor": outro_vetor(1)}, "MODELO_DIFERENTE"),
        ({"modelo": MODELO, "vetor": base64.b64encode(b"\x01" * 16).decode()}, "VETOR_INVALIDO"),
    ],
)
def test_vetor_recusado_nao_mexe_no_indice(
    cliente: TestClient, cabecalhos: dict[str, str], item: dict[str, str], codigo: str
) -> None:
    resposta = cliente.post("/indice/substituir", headers=cabecalhos, json={"vetores": [
        {"foto_id": 1, "pessoa_id": 1, **item},
    ]})

    assert resposta.status_code == 422
    assert resposta.json()["detail"]["codigo"] == codigo
    assert cliente.get("/saude", headers=cabecalhos).json()["indice"]["vetores"] == 0


def test_rotas_do_indice_exigem_a_chave(cliente: TestClient, foto_jpeg: bytes) -> None:
    assert cliente.post("/indice/substituir", json={"vetores": []}).status_code == 401
    assert cliente.post("/indice/adicionar", json={"vetores": []}).status_code == 401
    assert cliente.post("/indice/remover", json={"pessoa_id": 1}).status_code == 401
    assert cliente.post("/identificar", content=foto_jpeg, headers={"Content-Type": "image/jpeg"}).status_code == 401

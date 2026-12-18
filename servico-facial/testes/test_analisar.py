"""Rota /analisar: rostos, qualidade, vetor, tempos e recusa de entradas ruins."""

from __future__ import annotations

import base64
from pathlib import Path

import cv2
import numpy as np
import pytest
from fastapi.testclient import TestClient

IMAGEM_COM_ROSTO = Path(__file__).parent / "imagens" / "astronauta.png"


@pytest.fixture(scope="module")
def foto() -> np.ndarray:
    if not IMAGEM_COM_ROSTO.is_file():
        pytest.fail("Imagem de teste ausente. Rode: python baixar_modelos.py --imagens-de-teste")

    return cv2.imread(str(IMAGEM_COM_ROSTO))


def jpeg(imagem: np.ndarray) -> bytes:
    return cv2.imencode(".jpg", imagem, [cv2.IMWRITE_JPEG_QUALITY, 90])[1].tobytes()


def enviar(cliente: TestClient, cabecalhos: dict[str, str], conteudo: bytes, tipo: str = "image/jpeg"):
    return cliente.post("/analisar", content=conteudo, headers={**cabecalhos, "Content-Type": tipo})


def vetor(resposta_json: dict) -> np.ndarray:
    return np.frombuffer(base64.b64decode(resposta_json["vetor"]), dtype="<f4")


def test_analisa_o_rosto_e_devolve_vetor_qualidade_e_tempos(
    cliente: TestClient, cabecalhos: dict[str, str], foto: np.ndarray
) -> None:
    resposta = enviar(cliente, cabecalhos, jpeg(foto))

    assert resposta.status_code == 200
    dados = resposta.json()
    assert dados["rostos"] == 1
    assert dados["dimensoes"] == 128
    assert dados["modelo"] == "SFace 2021dec"
    assert dados["rosto"]["confianca"] > 0.9
    assert np.linalg.norm(vetor(dados)) == pytest.approx(1.0, abs=1e-4)

    qualidade = dados["qualidade"]
    assert qualidade["tamanho_rosto"] > 80
    assert qualidade["nitidez"] > 0
    assert abs(qualidade["rotacao_graus"]) < 30
    assert abs(qualidade["desvio_horizontal"]) < 0.5
    assert set(dados["tempos"]) == {"decodificacao", "deteccao", "alinhamento", "extracao", "qualidade", "total"}


def test_mesma_pessoa_em_outra_escala_fica_parecida(
    cliente: TestClient, cabecalhos: dict[str, str], foto: np.ndarray
) -> None:
    menor = cv2.resize(foto, None, fx=0.6, fy=0.6, interpolation=cv2.INTER_AREA)

    original = vetor(enviar(cliente, cabecalhos, jpeg(foto)).json())
    reduzida = vetor(enviar(cliente, cabecalhos, jpeg(menor)).json())

    # 0,363 é o limiar de referência da OpenCV para "mesma pessoa".
    assert float(original @ reduzida) > 0.8


def test_png_tambem_e_aceito(cliente: TestClient, cabecalhos: dict[str, str], foto: np.ndarray) -> None:
    png = cv2.imencode(".png", foto)[1].tobytes()

    assert enviar(cliente, cabecalhos, png, "image/png").json()["rostos"] == 1


def test_imagem_sem_rosto(cliente: TestClient, cabecalhos: dict[str, str]) -> None:
    parede = np.full((300, 300, 3), 128, dtype=np.uint8)

    dados = enviar(cliente, cabecalhos, jpeg(parede)).json()

    assert dados["rostos"] == 0
    assert dados["vetor"] is None


def test_conta_todos_os_rostos(cliente: TestClient, cabecalhos: dict[str, str], foto: np.ndarray) -> None:
    dois = cv2.hconcat([foto, foto])

    assert enviar(cliente, cabecalhos, jpeg(dois)).json()["rostos"] == 2


def test_conteudo_que_nao_e_imagem_e_recusado(cliente: TestClient, cabecalhos: dict[str, str]) -> None:
    resposta = enviar(cliente, cabecalhos, b"<?php echo 'oi'; ?>")

    assert resposta.status_code == 415
    assert resposta.json()["detail"]["codigo"] == "FORMATO_INVALIDO"


def test_tipo_de_conteudo_errado_e_recusado(
    cliente: TestClient, cabecalhos: dict[str, str], foto: np.ndarray
) -> None:
    assert enviar(cliente, cabecalhos, jpeg(foto), "application/octet-stream").status_code == 415


def test_jpeg_corrompido_e_recusado(cliente: TestClient, cabecalhos: dict[str, str]) -> None:
    resposta = enviar(cliente, cabecalhos, b"\xff\xd8\xff" + b"lixo" * 100)

    assert resposta.status_code == 422
    assert resposta.json()["detail"]["codigo"] == "IMAGEM_ILEGIVEL"


def test_imagem_vazia_e_recusada(cliente: TestClient, cabecalhos: dict[str, str]) -> None:
    assert enviar(cliente, cabecalhos, b"").status_code == 422


def test_imagem_acima_do_limite_e_recusada(
    monkeypatch: pytest.MonkeyPatch, cabecalhos: dict[str, str], foto: np.ndarray
) -> None:
    from conftest import CHAVE_DE_TESTE
    from principal import app

    monkeypatch.setenv("SERVICO_FACIAL_CHAVE", CHAVE_DE_TESTE)
    monkeypatch.setenv("SERVICO_FACIAL_TAMANHO_MAXIMO", "1000")

    with TestClient(app) as cliente_limitado:
        resposta = enviar(cliente_limitado, cabecalhos, jpeg(foto))

    assert resposta.status_code == 413
    assert resposta.json()["detail"]["codigo"] == "IMAGEM_PESADA_DEMAIS"


def test_analisar_sem_chave_e_recusado(cliente: TestClient, foto: np.ndarray) -> None:
    resposta = cliente.post("/analisar", content=jpeg(foto), headers={"Content-Type": "image/jpeg"})

    assert resposta.status_code == 401

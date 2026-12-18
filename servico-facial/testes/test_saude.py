"""Rota /saude e exigência da chave do serviço."""

from __future__ import annotations

from fastapi.testclient import TestClient


def test_saude_com_chave_informa_os_modelos(cliente: TestClient, cabecalhos: dict[str, str]) -> None:
    resposta = cliente.get("/saude", headers=cabecalhos)

    assert resposta.status_code == 200
    assert resposta.json() == {
        "situacao": "ok",
        "modelos": {"deteccao": "YuNet 2023mar", "reconhecimento": "SFace 2021dec"},
    }


def test_saude_sem_chave_e_recusada(cliente: TestClient) -> None:
    assert cliente.get("/saude").status_code == 401


def test_saude_com_chave_errada_e_recusada(cliente: TestClient) -> None:
    resposta = cliente.get("/saude", headers={"X-Chave-Servico": "x" * 60})

    assert resposta.status_code == 401


def test_documentacao_automatica_fica_desligada(cliente: TestClient, cabecalhos: dict[str, str]) -> None:
    for caminho in ("/docs", "/redoc", "/openapi.json"):
        assert cliente.get(caminho, headers=cabecalhos).status_code == 404

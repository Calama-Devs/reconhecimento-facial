"""Configuração comum dos testes: chave de teste e cliente HTTP com o ciclo de vida do serviço."""

from __future__ import annotations

from collections.abc import Iterator

import pytest
from fastapi.testclient import TestClient

CHAVE_DE_TESTE = "chave-de-teste-com-mais-de-trinta-e-dois-caracteres"


@pytest.fixture
def cliente(monkeypatch: pytest.MonkeyPatch) -> Iterator[TestClient]:
    monkeypatch.setenv("SERVICO_FACIAL_CHAVE", CHAVE_DE_TESTE)

    from principal import app

    with TestClient(app) as cliente_http:
        yield cliente_http


@pytest.fixture
def cabecalhos() -> dict[str, str]:
    return {"X-Chave-Servico": CHAVE_DE_TESTE}

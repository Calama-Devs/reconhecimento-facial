"""Configuração mínima e conferência dos modelos pelo hash."""

from __future__ import annotations

from pathlib import Path

import pytest

from configuracao import carregar_configuracao
from modelos_faciais import DETECCAO, MotorFacial, conferir_modelo, sha256_do_arquivo


def test_chave_curta_impede_o_servico_de_subir(monkeypatch: pytest.MonkeyPatch) -> None:
    monkeypatch.setenv("SERVICO_FACIAL_CHAVE", "curta")

    with pytest.raises(RuntimeError, match="32 caracteres"):
        carregar_configuracao()


def test_sem_chave_o_servico_nao_sobe(monkeypatch: pytest.MonkeyPatch) -> None:
    monkeypatch.delenv("SERVICO_FACIAL_CHAVE", raising=False)

    with pytest.raises(RuntimeError):
        carregar_configuracao()


def test_modelo_ausente_e_recusado(tmp_path: Path) -> None:
    with pytest.raises(FileNotFoundError, match="baixar_modelos"):
        MotorFacial(tmp_path)


def test_modelo_adulterado_e_recusado(tmp_path: Path) -> None:
    (tmp_path / DETECCAO.arquivo).write_bytes(b"isto nao e o modelo")

    with pytest.raises(ValueError, match="hash"):
        conferir_modelo(tmp_path, DETECCAO)


def test_sha256_do_arquivo(tmp_path: Path) -> None:
    arquivo = tmp_path / "a.txt"
    arquivo.write_bytes(b"abc")

    assert sha256_do_arquivo(arquivo) == (
        "ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad"
    )

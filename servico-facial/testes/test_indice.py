"""Índice em memória: inclusão, troca, remoção, busca por pessoa e assinatura."""

from __future__ import annotations

import base64
import hashlib

import numpy as np
import pytest

from indice import DIMENSOES, Indice, VetorInvalido, decodificar_vetor


def vetor_aleatorio(semente: int) -> np.ndarray:
    vetor = np.random.default_rng(semente).normal(size=DIMENSOES).astype(np.float32)

    return vetor / np.linalg.norm(vetor)


def assinatura(fotos: list[int]) -> str:
    return hashlib.sha256(",".join(str(foto) for foto in sorted(fotos)).encode()).hexdigest()


def test_busca_devolve_cada_pessoa_uma_vez_pela_foto_mais_parecida() -> None:
    alvo = vetor_aleatorio(1)
    parecido = alvo + 0.05 * vetor_aleatorio(2)
    indice = Indice()
    indice.substituir([
        (10, 1, parecido / np.linalg.norm(parecido)),
        (11, 1, vetor_aleatorio(3)),
        (20, 2, vetor_aleatorio(4)),
        (30, 3, vetor_aleatorio(5)),
    ])

    candidatos = indice.buscar(alvo, 2)

    assert [candidato.pessoa_id for candidato in candidatos][0] == 1
    assert candidatos[0].foto_id == 10
    assert candidatos[0].similaridade > 0.9
    assert len(candidatos) == 2
    assert len({candidato.pessoa_id for candidato in candidatos}) == 2
    assert candidatos[0].similaridade >= candidatos[1].similaridade


def test_indice_vazio_nao_tem_candidatos() -> None:
    assert Indice().buscar(vetor_aleatorio(1), 3) == []


def test_adicionar_troca_a_foto_que_ja_estava() -> None:
    indice = Indice()
    indice.adicionar([(10, 1, vetor_aleatorio(1))])
    indice.adicionar([(10, 1, vetor_aleatorio(2)), (11, 1, vetor_aleatorio(3))])

    assert indice.situacao()["vetores"] == 2
    assert indice.buscar(vetor_aleatorio(2), 1)[0].foto_id == 10


def test_remover_por_pessoa_e_por_foto() -> None:
    indice = Indice()
    indice.substituir([(10, 1, vetor_aleatorio(1)), (11, 1, vetor_aleatorio(2)), (20, 2, vetor_aleatorio(3))])

    assert indice.remover(pessoa_id=1) == 2
    assert indice.remover(fotos=[20, 999]) == 1
    assert indice.situacao()["vetores"] == 0


def test_assinatura_independe_da_ordem_de_inclusao() -> None:
    indice = Indice()
    indice.adicionar([(30, 3, vetor_aleatorio(1))])
    indice.adicionar([(10, 1, vetor_aleatorio(2)), (20, 2, vetor_aleatorio(3))])

    situacao = indice.situacao()

    assert situacao == {"vetores": 3, "pessoas": 3, "assinatura": assinatura([10, 20, 30])}
    assert Indice().situacao()["assinatura"] == assinatura([])


def test_foto_repetida_no_mesmo_pedido_e_recusada() -> None:
    with pytest.raises(VetorInvalido):
        Indice().substituir([(10, 1, vetor_aleatorio(1)), (10, 2, vetor_aleatorio(2))])


@pytest.mark.parametrize(
    "texto",
    [
        "nao-e-base64!!",
        base64.b64encode(b"\x00" * 100).decode(),
        base64.b64encode(np.zeros(DIMENSOES, dtype="<f4").tobytes()).decode(),
        base64.b64encode(np.full(DIMENSOES, np.nan, dtype="<f4").tobytes()).decode(),
    ],
)
def test_vetor_fora_do_formato_e_recusado(texto: str) -> None:
    with pytest.raises(VetorInvalido):
        decodificar_vetor(texto)


def test_vetor_valido_volta_normalizado() -> None:
    bruto = (3 * vetor_aleatorio(1)).astype("<f4").tobytes()

    assert np.linalg.norm(decodificar_vetor(base64.b64encode(bruto).decode())) == pytest.approx(1.0)

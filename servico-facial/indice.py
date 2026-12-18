"""Índice em memória dos vetores faciais cadastrados.

Uma matriz NumPy (uma linha por foto, vetores normalizados) comparada por produto escalar, que é a
similaridade de cosseno. O serviço não acessa o banco: o app web preenche o índice ao subir o serviço
(substituir) e o mantém a cada cadastro ou exclusão (adicionar e remover).

A assinatura é o SHA-256 dos ids das fotos em ordem crescente. O app calcula a mesma coisa a partir do
banco; se não bater, ele manda o índice inteiro de novo.
"""

from __future__ import annotations

import base64
import binascii
import hashlib
import threading
from dataclasses import dataclass

import numpy as np

DIMENSOES = 128


class VetorInvalido(ValueError):
    """Vetor que não tem o formato do modelo em uso."""


@dataclass(frozen=True)
class Candidato:
    pessoa_id: int
    foto_id: int
    similaridade: float


def decodificar_vetor(texto: str) -> np.ndarray:
    """Base64 de 128 float32 little-endian, finitos e não nulos. Devolve o vetor normalizado."""
    try:
        bruto = base64.b64decode(texto, validate=True)
    except (binascii.Error, ValueError) as erro:
        raise VetorInvalido("O vetor não está em base64.") from erro

    if len(bruto) != DIMENSOES * 4:
        raise VetorInvalido(f"O vetor precisa ter {DIMENSOES} dimensões.")

    vetor = np.frombuffer(bruto, dtype="<f4").astype(np.float32)
    norma = float(np.linalg.norm(vetor))

    if not np.isfinite(vetor).all() or norma == 0.0:
        raise VetorInvalido("O vetor tem valores inválidos.")

    return vetor / norma


class Indice:
    """Vetores por foto, com a pessoa dona de cada foto. Seguro para uso por várias requisições."""

    def __init__(self) -> None:
        self._trava = threading.Lock()
        self._matriz = np.empty((0, DIMENSOES), dtype=np.float32)
        self._fotos = np.empty(0, dtype=np.int64)
        self._pessoas = np.empty(0, dtype=np.int64)

    def substituir(self, entradas: list[tuple[int, int, np.ndarray]]) -> None:
        """Troca o índice inteiro de uma vez (foto_id, pessoa_id, vetor)."""
        matriz, fotos, pessoas = self._montar(entradas)

        with self._trava:
            self._matriz, self._fotos, self._pessoas = matriz, fotos, pessoas

    def adicionar(self, entradas: list[tuple[int, int, np.ndarray]]) -> None:
        """Inclui fotos; uma foto que já estava no índice é trocada pela nova."""
        novas_matriz, novas_fotos, novas_pessoas = self._montar(entradas)

        with self._trava:
            manter = ~np.isin(self._fotos, novas_fotos)
            self._matriz = np.vstack([self._matriz[manter], novas_matriz])
            self._fotos = np.concatenate([self._fotos[manter], novas_fotos])
            self._pessoas = np.concatenate([self._pessoas[manter], novas_pessoas])

    def remover(self, pessoa_id: int | None = None, fotos: list[int] | None = None) -> int:
        """Retira as fotos de uma pessoa e/ou as fotos indicadas. Devolve quantas saíram."""
        with self._trava:
            sair = np.isin(self._fotos, np.asarray(fotos or [], dtype=np.int64))

            if pessoa_id is not None:
                sair |= self._pessoas == pessoa_id

            self._matriz = self._matriz[~sair]
            self._fotos = self._fotos[~sair]
            self._pessoas = self._pessoas[~sair]

            return int(sair.sum())

    def buscar(self, vetor: np.ndarray, quantidade: int) -> list[Candidato]:
        """As pessoas mais parecidas, cada uma com a sua foto mais parecida, da maior para a menor."""
        with self._trava:
            matriz, fotos, pessoas = self._matriz, self._fotos, self._pessoas

        if len(fotos) == 0:
            return []

        similaridades = matriz @ vetor.astype(np.float32)
        candidatos: list[Candidato] = []
        vistas: set[int] = set()

        for posicao in np.argsort(-similaridades):
            pessoa = int(pessoas[posicao])

            if pessoa in vistas:
                continue

            vistas.add(pessoa)
            candidatos.append(Candidato(pessoa, int(fotos[posicao]), round(float(similaridades[posicao]), 4)))

            if len(candidatos) == quantidade:
                break

        return candidatos

    def situacao(self) -> dict[str, object]:
        with self._trava:
            fotos, pessoas = self._fotos, self._pessoas

        ids = ",".join(str(foto) for foto in sorted(fotos.tolist()))

        return {
            "vetores": int(len(fotos)),
            "pessoas": int(len(np.unique(pessoas))),
            "assinatura": hashlib.sha256(ids.encode("ascii")).hexdigest(),
        }

    @staticmethod
    def _montar(entradas: list[tuple[int, int, np.ndarray]]) -> tuple[np.ndarray, np.ndarray, np.ndarray]:
        fotos = [foto for foto, _, _ in entradas]

        if len(fotos) != len(set(fotos)):
            raise VetorInvalido("A mesma foto aparece mais de uma vez.")

        if not entradas:
            return np.empty((0, DIMENSOES), dtype=np.float32), np.empty(0, np.int64), np.empty(0, np.int64)

        return (
            np.vstack([vetor for _, _, vetor in entradas]).astype(np.float32),
            np.asarray(fotos, dtype=np.int64),
            np.asarray([pessoa for _, pessoa, _ in entradas], dtype=np.int64),
        )

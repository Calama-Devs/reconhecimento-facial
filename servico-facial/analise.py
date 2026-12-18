"""Análise de uma imagem: decodificação, detecção, alinhamento, vetor e medidas de qualidade.

Nada da imagem é guardado nem vai para o log. As medidas são devolvidas como números; quem decide
se a qualidade basta é o app web, com os limites dele.
"""

from __future__ import annotations

import base64
import math
import time
from dataclasses import asdict, dataclass

import cv2
import numpy as np

from configuracao import LADO_MAXIMO_IMAGEM
from indice import DIMENSOES, Indice
from modelos_faciais import RECONHECIMENTO, MotorFacial

# As imagens maiores são reduzidas antes da detecção: o recorte enviado pelo navegador já tem
# no máximo 480 px, e o rosto precisa de bem menos que isso para o SFace (112 x 112).
LADO_MAXIMO_ANALISE = 640
ASSINATURAS = (b"\xff\xd8\xff", b"\x89PNG\r\n\x1a\n")


class ImagemRecusada(Exception):
    """Imagem que não pode ser analisada; vira uma resposta 4xx com código e mensagem."""

    def __init__(self, status: int, codigo: str, mensagem: str) -> None:
        super().__init__(mensagem)
        self.status = status
        self.codigo = codigo
        self.mensagem = mensagem


class Cronometro:
    """Mede, em milissegundos, cada etapa desde a anterior."""

    def __init__(self) -> None:
        self.inicio = self.ultima = time.perf_counter()
        self.etapas: dict[str, float] = {}

    def marcar(self, etapa: str) -> None:
        agora = time.perf_counter()
        self.etapas[etapa] = round((agora - self.ultima) * 1000, 2)
        self.ultima = agora

    def tempos(self) -> dict[str, float]:
        return {**self.etapas, "total": round((time.perf_counter() - self.inicio) * 1000, 2)}


def decodificar(conteudo: bytes) -> np.ndarray:
    """JPEG ou PNG, conferido pelo conteúdo e não pelo nome ou tipo informado."""
    if not conteudo.startswith(ASSINATURAS):
        raise ImagemRecusada(415, "FORMATO_INVALIDO", "Envie uma imagem JPEG ou PNG.")

    imagem = cv2.imdecode(np.frombuffer(conteudo, dtype=np.uint8), cv2.IMREAD_COLOR)

    if imagem is None:
        raise ImagemRecusada(422, "IMAGEM_ILEGIVEL", "Não foi possível ler a imagem.")

    if max(imagem.shape[:2]) > LADO_MAXIMO_IMAGEM:
        raise ImagemRecusada(422, "IMAGEM_GRANDE_DEMAIS", "A imagem tem dimensões grandes demais.")

    return imagem


def reduzir(imagem: np.ndarray) -> np.ndarray:
    altura, largura = imagem.shape[:2]
    escala = LADO_MAXIMO_ANALISE / max(altura, largura)

    if escala >= 1:
        return imagem

    return cv2.resize(imagem, (round(largura * escala), round(altura * escala)), interpolation=cv2.INTER_AREA)


def medir_qualidade(imagem: np.ndarray, rosto: np.ndarray, recorte: np.ndarray) -> dict[str, float]:
    """Medidas do rosto principal.

    - tamanho_rosto: menor lado da caixa do rosto, em pixels da imagem analisada.
    - proporcao_rosto: largura do rosto sobre a largura da imagem.
    - nitidez: variância do laplaciano no recorte alinhado (112 x 112), comparável entre fotos.
    - rotacao_graus: inclinação da linha dos olhos (0 = olhos na horizontal).
    - desvio_horizontal: deslocamento do nariz em relação ao meio dos olhos, sobre a distância
      entre os olhos (0 = de frente; o sinal indica o lado).
    - desvio_vertical: distância do nariz à linha dos olhos, sobre a distância entre os olhos
      (de frente costuma ficar perto de 0,5; cabeça baixa ou erguida afasta desse valor).
    """
    x, y, largura, altura = rosto[:4]
    olho_direito, olho_esquerdo, nariz = rosto[4:6], rosto[6:8], rosto[8:10]

    entre_olhos = olho_esquerdo - olho_direito
    distancia_olhos = max(float(np.hypot(*entre_olhos)), 1e-6)
    meio_olhos = (olho_direito + olho_esquerdo) / 2

    cinza = cv2.cvtColor(recorte, cv2.COLOR_BGR2GRAY)

    return {
        "tamanho_rosto": int(round(min(largura, altura))),
        "proporcao_rosto": round(float(largura) / imagem.shape[1], 3),
        "nitidez": round(float(cv2.Laplacian(cinza, cv2.CV_64F).var()), 1),
        "rotacao_graus": round(math.degrees(math.atan2(entre_olhos[1], entre_olhos[0])), 1),
        "desvio_horizontal": round(float(nariz[0] - meio_olhos[0]) / distancia_olhos, 3),
        "desvio_vertical": round(float(nariz[1] - meio_olhos[1]) / distancia_olhos, 3),
    }


@dataclass
class Exame:
    """Resultado interno da análise do maior rosto de uma imagem."""

    rostos: int
    largura: int
    altura: int
    principal: np.ndarray | None = None
    vetor: np.ndarray | None = None
    qualidade: dict[str, float] | None = None


def examinar(motor: MotorFacial, conteudo: bytes, cronometro: Cronometro) -> Exame:
    """Decodifica, detecta, alinha o maior rosto, extrai o vetor normalizado e mede a qualidade."""
    imagem = reduzir(decodificar(conteudo))
    altura, largura = imagem.shape[:2]
    cronometro.marcar("decodificacao")

    with motor.trava:
        motor.detector.setInputSize((largura, altura))
        _, rostos = motor.detector.detect(imagem)
        cronometro.marcar("deteccao")

        if rostos is None or len(rostos) == 0:
            return Exame(rostos=0, largura=largura, altura=altura)

        principal = max(rostos, key=lambda rosto: rosto[2] * rosto[3])
        recorte = motor.reconhecedor.alignCrop(imagem, principal)
        cronometro.marcar("alinhamento")

        vetor = motor.reconhecedor.feature(recorte).astype(np.float32).flatten()
        cronometro.marcar("extracao")

    vetor /= max(float(np.linalg.norm(vetor)), 1e-12)
    qualidade = medir_qualidade(imagem, principal, recorte)
    cronometro.marcar("qualidade")

    return Exame(len(rostos), largura, altura, principal, vetor, qualidade)


def descrever_rosto(exame: Exame) -> dict[str, object] | None:
    if exame.principal is None:
        return None

    x, y, largura, altura = (int(round(float(valor))) for valor in exame.principal[:4])

    return {
        "caixa": {"x": x, "y": y, "largura": largura, "altura": altura},
        "confianca": round(float(exame.principal[14]), 4),
    }


def analisar(motor: MotorFacial, conteudo: bytes) -> dict[str, object]:
    """Rostos, qualidade e vetor do maior rosto (float32 little-endian em base64), para cadastro."""
    cronometro = Cronometro()
    exame = examinar(motor, conteudo, cronometro)
    vetor = None

    if exame.vetor is not None:
        vetor = base64.b64encode(exame.vetor.astype("<f4").tobytes()).decode("ascii")

    return {
        "rostos": exame.rostos,
        "rosto": descrever_rosto(exame),
        "qualidade": exame.qualidade,
        "imagem": {"largura": exame.largura, "altura": exame.altura},
        "modelo": RECONHECIMENTO.nome,
        "dimensoes": DIMENSOES,
        "vetor": vetor,
        "tempos": cronometro.tempos(),
    }


def identificar(motor: MotorFacial, indice: Indice, conteudo: bytes, quantidade: int) -> dict[str, object]:
    """As pessoas mais parecidas com o maior rosto da imagem. A decisão fica com o app web."""
    cronometro = Cronometro()
    exame = examinar(motor, conteudo, cronometro)
    candidatos = []

    if exame.vetor is not None:
        candidatos = indice.buscar(exame.vetor, quantidade)
        cronometro.marcar("busca")

    return {
        "rostos": exame.rostos,
        "rosto": descrever_rosto(exame),
        "qualidade": exame.qualidade,
        "modelo": RECONHECIMENTO.nome,
        "candidatos": [asdict(candidato) for candidato in candidatos],
        "tempos": cronometro.tempos(),
    }

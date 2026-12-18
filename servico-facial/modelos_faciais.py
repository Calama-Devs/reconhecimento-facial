"""Modelos de detecção (YuNet) e reconhecimento (SFace) do OpenCV Zoo.

YuNet é MIT e SFace é Apache 2.0. Os hashes SHA-256 são os publicados pelo OpenCV Zoo nos
ponteiros Git LFS; um arquivo com hash diferente é recusado, no download e ao carregar.
"""

from __future__ import annotations

import hashlib
import threading
from dataclasses import dataclass
from pathlib import Path

import cv2

ENDERECO_ZOO = "https://media.githubusercontent.com/media/opencv/opencv_zoo/main/models"


@dataclass(frozen=True)
class ArquivoVerificado:
    nome: str
    arquivo: str
    url: str
    sha256: str
    tamanho: int


DETECCAO = ArquivoVerificado(
    nome="YuNet 2023mar",
    arquivo="face_detection_yunet_2023mar.onnx",
    url=f"{ENDERECO_ZOO}/face_detection_yunet/face_detection_yunet_2023mar.onnx",
    sha256="8f2383e4dd3cfbb4553ea8718107fc0423210dc964f9f4280604804ed2552fa4",
    tamanho=232_589,
)

RECONHECIMENTO = ArquivoVerificado(
    nome="SFace 2021dec",
    arquivo="face_recognition_sface_2021dec.onnx",
    url=f"{ENDERECO_ZOO}/face_recognition_sface/face_recognition_sface_2021dec.onnx",
    sha256="0ba9fbfa01b5270c96627c4ef784da859931e02f04419c829e83484087c34e79",
    tamanho=38_696_353,
)

MODELOS = (DETECCAO, RECONHECIMENTO)

# Confiança mínima de detecção e supressão de caixas sobrepostas, valores de referência do OpenCV.
CONFIANCA_MINIMA = 0.9
SOBREPOSICAO_MAXIMA = 0.3
MAXIMO_DE_ROSTOS = 5000


def sha256_do_arquivo(caminho: Path) -> str:
    resumo = hashlib.sha256()

    with caminho.open("rb") as arquivo:
        for bloco in iter(lambda: arquivo.read(1024 * 1024), b""):
            resumo.update(bloco)

    return resumo.hexdigest()


def conferir_modelo(pasta: Path, modelo: ArquivoVerificado) -> Path:
    """Devolve o caminho do modelo, se existir e tiver o hash publicado."""
    caminho = pasta / modelo.arquivo

    if not caminho.is_file():
        raise FileNotFoundError(
            f"Modelo {modelo.nome} ausente em {caminho}. Rode: python baixar_modelos.py"
        )

    if sha256_do_arquivo(caminho) != modelo.sha256:
        raise ValueError(f"O arquivo do modelo {modelo.nome} não confere com o hash publicado.")

    return caminho


class MotorFacial:
    """Carrega os dois modelos uma vez, na inicialização do serviço.

    Os objetos do OpenCV não podem ser usados por duas requisições ao mesmo tempo: quem os usa
    segura a trava. O próprio OpenCV já usa todos os núcleos em cada análise.
    """

    def __init__(self, pasta: Path) -> None:
        self.trava = threading.Lock()
        self.detector = cv2.FaceDetectorYN.create(
            str(conferir_modelo(pasta, DETECCAO)),
            "",
            (320, 320),
            CONFIANCA_MINIMA,
            SOBREPOSICAO_MAXIMA,
            MAXIMO_DE_ROSTOS,
        )
        self.reconhecedor = cv2.FaceRecognizerSF.create(
            str(conferir_modelo(pasta, RECONHECIMENTO)), ""
        )

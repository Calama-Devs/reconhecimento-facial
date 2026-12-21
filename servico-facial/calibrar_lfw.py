"""Calibragem do limiar com o LFW (Labeled Faces in the Wild), só na máquina de desenvolvimento.

Usa o mesmo motor do serviço (YuNet + SFace, função examinar) e o mesmo índice (uma candidata por
pessoa, a foto mais parecida), e mostra duas medidas:

1. Verificação 1:1, no protocolo oficial do LFW (pairs.txt): 3.000 pares da mesma pessoa e 3.000
   de pessoas diferentes. É a medida com que o limiar padrão do SFace (0,363) foi publicado.
2. Identificação 1:N aberta, como o sistema funciona: cada pessoa com duas fotos ou mais entra no
   índice com até 3 fotos (como no cadastro); as demais fotos dela são tentativas da própria
   pessoa, e as fotos de quem tem uma foto só são tentativas de quem não tem cadastro.

As imagens são de terceiros: rode fora do repositório, não grave vetores nem imagens e apague a
pasta do LFW ao terminar. Só os números saem daqui.

O site original (vis-www.cs.umass.edu/lfw) saiu do ar; a cópia usada pelo scikit-learn, com as somas
publicadas no código dele, é a do figshare. Confira a SHA-256 antes de extrair:

    lfw.tgz    https://ndownloader.figshare.com/files/5976018  (180.566.744 bytes)
               055f7d9c632d7370e6fb4afc7468d40f970c34a80d4c6f50ffec63f5a8d536c0
    pairs.txt  https://ndownloader.figshare.com/files/5976006  (155.335 bytes)
               ea42330c62c92989f9d7c03237ed5d591365e89b3e649747777b70e692dc1592

    python calibrar_lfw.py --pasta C:/caminho/lfw --pares C:/caminho/pairs.txt
"""

from __future__ import annotations

import argparse
import os
import sys
import time
from pathlib import Path

import numpy as np

from analise import Cronometro, ImagemRecusada, examinar
from configuracao import PASTA_DO_SERVICO
from indice import Indice
from modelos_faciais import MotorFacial

FOTOS_POR_PESSOA = 3
LIMIARES = [round(0.25 + passo * 0.01, 2) for passo in range(41)]  # 0,25 a 0,65
MARGENS = (0.0, 0.05, 0.08)


def percentil(valores: np.ndarray, p: float) -> float:
    """Posição mais próxima (nearest rank), igual ao helper do PHP e às consultas SQL."""
    ordenados = np.sort(valores)
    posicao = max(1, int(np.ceil(p / 100 * len(ordenados))))

    return float(ordenados[posicao - 1])


def extrair(motor: MotorFacial, caminho: Path) -> np.ndarray | None:
    try:
        exame = examinar(motor, caminho.read_bytes(), Cronometro())
    except ImagemRecusada:
        return None

    return exame.vetor


def carregar_vetores(motor: MotorFacial, pasta: Path) -> tuple[dict[str, list[np.ndarray | None]], int]:
    """Vetor de cada foto, por pessoa, na ordem do número da foto. None quando não achou rosto."""
    pessoas: dict[str, list[np.ndarray | None]] = {}
    sem_rosto = 0
    pastas = sorted(p for p in pasta.iterdir() if p.is_dir())
    inicio = time.perf_counter()

    for numero, pasta_pessoa in enumerate(pastas, start=1):
        vetores = [extrair(motor, foto) for foto in sorted(pasta_pessoa.glob("*.jpg"))]
        sem_rosto += sum(vetor is None for vetor in vetores)
        pessoas[pasta_pessoa.name] = vetores

        if numero % 500 == 0:
            print(f"  {numero} de {len(pastas)} pessoas ({time.perf_counter() - inicio:.0f} s)", file=sys.stderr)

    return pessoas, sem_rosto


def ler_pares(arquivo: Path) -> list[tuple[str, int, str, int]]:
    pares = []

    for linha in arquivo.read_text(encoding="utf-8").splitlines()[1:]:
        partes = linha.split("\t")

        if len(partes) == 3:
            pares.append((partes[0], int(partes[1]), partes[0], int(partes[2])))
        elif len(partes) == 4:
            pares.append((partes[0], int(partes[1]), partes[2], int(partes[3])))

    return pares


def verificacao(pessoas: dict[str, list[np.ndarray | None]], pares: list[tuple[str, int, str, int]]) -> None:
    mesma, diferentes, perdidos = [], [], 0

    for nome_a, foto_a, nome_b, foto_b in pares:
        a = pessoas.get(nome_a, [])[foto_a - 1] if foto_a <= len(pessoas.get(nome_a, [])) else None
        b = pessoas.get(nome_b, [])[foto_b - 1] if foto_b <= len(pessoas.get(nome_b, [])) else None

        if a is None or b is None:
            perdidos += 1
            continue

        (mesma if nome_a == nome_b else diferentes).append(float(a @ b))

    mesma_np, diferentes_np = np.array(mesma), np.array(diferentes)

    print("\n=== 1. Verificação 1:1 (protocolo pairs.txt do LFW) ===")
    print(f"Pares da mesma pessoa: {len(mesma_np)}; de pessoas diferentes: {len(diferentes_np)}; "
          f"sem rosto detectado: {perdidos}")
    print("Mesma pessoa     -> menor {:.3f}  p1 {:.3f}  p5 {:.3f}  mediana {:.3f}".format(
        mesma_np.min(), percentil(mesma_np, 1), percentil(mesma_np, 5), percentil(mesma_np, 50)))
    print("Pessoas diferentes -> mediana {:.3f}  p95 {:.3f}  p99 {:.3f}  p99,9 {:.3f}  maior {:.3f}".format(
        percentil(diferentes_np, 50), percentil(diferentes_np, 95), percentil(diferentes_np, 99),
        percentil(diferentes_np, 99.9), diferentes_np.max()))
    print("\nlimiar  recusas_indevidas  aceitacoes_indevidas  acerto_geral")

    for limiar in LIMIARES:
        recusas = float(np.mean(mesma_np < limiar)) * 100
        aceitacoes = float(np.mean(diferentes_np >= limiar)) * 100
        acerto = (np.sum(mesma_np >= limiar) + np.sum(diferentes_np < limiar)) / (len(mesma_np) + len(diferentes_np))
        print(f"{limiar:.2f}    {recusas:6.2f}%            {aceitacoes:6.2f}%              {acerto * 100:6.2f}%")


def identificacao(pessoas: dict[str, list[np.ndarray | None]]) -> None:
    validas = {nome: [v for v in vetores if v is not None] for nome, vetores in pessoas.items()}
    cadastradas = {nome: vetores for nome, vetores in validas.items() if len(vetores) >= 2}
    sem_cadastro = [vetores[0] for vetores in validas.values() if len(vetores) == 1]

    entradas, tentativas_proprias = [], []
    foto_id = 0

    for pessoa_id, (nome, vetores) in enumerate(sorted(cadastradas.items()), start=1):
        galeria = vetores[: min(FOTOS_POR_PESSOA, len(vetores) - 1)]

        for vetor in galeria:
            foto_id += 1
            entradas.append((foto_id, pessoa_id, vetor))  # a ordem do índice: foto, pessoa, vetor

        tentativas_proprias.extend((pessoa_id, vetor) for vetor in vetores[len(galeria):])

    indice = Indice()
    indice.substituir(entradas)

    # Para cada tentativa: pessoa e semelhança da 1ª e da 2ª colocadas.
    proprias = []

    for pessoa_id, vetor in tentativas_proprias:
        candidatos = indice.buscar(vetor, 2)
        segunda = candidatos[1].similaridade if len(candidatos) > 1 else -1.0
        proprias.append((candidatos[0].pessoa_id == pessoa_id, candidatos[0].similaridade, segunda))

    estranhas = []

    for vetor in sem_cadastro:
        candidatos = indice.buscar(vetor, 2)
        segunda = candidatos[1].similaridade if len(candidatos) > 1 else -1.0
        estranhas.append((candidatos[0].similaridade, segunda))

    certas = np.array([p[0] for p in proprias])
    sim_proprias = np.array([p[1] for p in proprias])
    seg_proprias = np.array([p[2] for p in proprias])
    sim_estranhas = np.array([e[0] for e in estranhas])
    seg_estranhas = np.array([e[1] for e in estranhas])
    diferenca = np.round(sim_proprias[certas] - seg_proprias[certas], 4)

    print("\n=== 2. Identificação 1:N aberta (como o sistema) ===")
    print(f"Pessoas no índice: {len(cadastradas)} ({len(entradas)} fotos, até {FOTOS_POR_PESSOA} por pessoa)")
    print(f"Tentativas de quem está cadastrado: {len(proprias)}; "
          f"em {int((~certas).sum())} a 1ª colocada foi outra pessoa")
    print(f"Tentativas de quem não tem cadastro: {len(estranhas)}")
    print("Própria pessoa (1ª certa) -> menor {:.3f}  p1 {:.3f}  p5 {:.3f}  mediana {:.3f}".format(
        sim_proprias[certas].min(), percentil(sim_proprias[certas], 1),
        percentil(sim_proprias[certas], 5), percentil(sim_proprias[certas], 50)))
    print("Sem cadastro (maior do índice) -> mediana {:.3f}  p95 {:.3f}  p99 {:.3f}  p99,9 {:.3f}  maior {:.3f}".format(
        percentil(sim_estranhas, 50), percentil(sim_estranhas, 95), percentil(sim_estranhas, 99),
        percentil(sim_estranhas, 99.9), sim_estranhas.max()))
    print("Margem da própria pessoa (1ª - 2ª) -> menor {:.3f}  p1 {:.3f}  p5 {:.3f}  mediana {:.3f}".format(
        diferenca.min(), percentil(diferenca, 1), percentil(diferenca, 5), percentil(diferenca, 50)))

    for margem in MARGENS:
        print(f"\nMargem {margem:.2f}")
        print("limiar  recusas_indevidas  aceitas_como_outra(cadastradas)  aceitas_sem_cadastro")

        for limiar in LIMIARES:
            aceitas = (sim_proprias >= limiar) & (np.round(sim_proprias - seg_proprias, 4) >= margem)
            recusas = float(np.mean(~(aceitas & certas))) * 100
            trocadas = int(np.sum(aceitas & ~certas))
            aceitas_estranhas = (sim_estranhas >= limiar) & (np.round(sim_estranhas - seg_estranhas, 4) >= margem)
            print(f"{limiar:.2f}    {recusas:6.2f}%            {trocadas:5d} ({trocadas / len(proprias) * 100:5.2f}%)"
                  f"                 {int(aceitas_estranhas.sum()):5d} ({float(aceitas_estranhas.mean()) * 100:5.2f}%)")


def main() -> int:
    argumentos = argparse.ArgumentParser(description=__doc__.splitlines()[0])
    argumentos.add_argument("--pasta", type=Path, required=True, help="pasta lfw/ extraída do lfw.tgz")
    argumentos.add_argument("--pares", type=Path, required=True, help="arquivo pairs.txt do LFW")
    opcoes = argumentos.parse_args()

    motor = MotorFacial(Path(os.environ.get("SERVICO_FACIAL_PASTA_MODELOS", PASTA_DO_SERVICO / "modelos")))
    print("Extraindo os vetores (ficam só na memória)...", file=sys.stderr)
    pessoas, sem_rosto = carregar_vetores(motor, opcoes.pasta)
    total = sum(len(v) for v in pessoas.values())
    print(f"Fotos: {total} de {len(pessoas)} pessoas; sem rosto detectado: {sem_rosto}")

    verificacao(pessoas, ler_pares(opcoes.pares))
    identificacao(pessoas)

    return 0


if __name__ == "__main__":
    raise SystemExit(main())

<?php

declare(strict_types=1);

namespace App\Reconhecimento;

/**
 * Motor de reconhecimento facial usado pela web, pelo celular e pelo RIF.
 *
 * Hoje a implementação é o serviço facial próprio (MotorServicoFacial). Quando a Control iD
 * liberar a identificação no servidor, outro motor pode entrar sem mexer nas regras.
 *
 * Os vetores circulam como bytes crus (float32 little-endian), do jeito que ficam no banco.
 * Os tempos vêm em milissegundos; "chamada" é o tempo total medido do lado do PHP.
 *
 * @phpstan-type Situacao array{modelo: string, indice: array{vetores: int, pessoas: int, assinatura: string}}
 * @phpstan-type Rosto array{caixa: array{x: int, y: int, largura: int, altura: int}, confianca: float}
 * @phpstan-type Analise array{
 *     rostos: int,
 *     rosto: Rosto|null,
 *     qualidade: array<string, float|int>|null,
 *     modelo: string,
 *     vetor: string|null,
 *     tempos: array<string, float>
 * }
 * @phpstan-type Candidato array{pessoa_id: int, foto_id: int, similaridade: float}
 * @phpstan-type Identificacao array{
 *     rostos: int,
 *     rosto: Rosto|null,
 *     qualidade: array<string, float|int>|null,
 *     modelo: string,
 *     candidatos: list<Candidato>,
 *     tempos: array<string, float>
 * }
 * @phpstan-type VetorDaFoto array{foto_id: int, pessoa_id: int, modelo: string, vetor: string}
 */
interface MotorReconhecimento
{
    /**
     * Modelo em uso e o que está no índice em memória.
     *
     * @return Situacao
     *
     * @throws MotorIndisponivel
     */
    public function situacao(): array;

    /**
     * Rostos, qualidade e vetor do maior rosto, para o cadastro de foto.
     *
     * @return Analise
     *
     * @throws ImagemRecusada
     * @throws MotorIndisponivel
     */
    public function analisar(string $imagem): array;

    /**
     * As pessoas mais parecidas com o maior rosto da imagem. A decisão fica com quem chama.
     *
     * @return Identificacao
     *
     * @throws ImagemRecusada
     * @throws MotorIndisponivel
     */
    public function identificar(string $imagem, int $quantidade = 3): array;

    /**
     * Troca o índice inteiro de uma vez.
     *
     * @param list<VetorDaFoto> $vetores
     *
     * @return array{vetores: int, pessoas: int, assinatura: string}
     *
     * @throws MotorIndisponivel
     */
    public function substituirIndice(array $vetores): array;

    /**
     * Inclui ou troca os vetores das fotos informadas.
     *
     * @param list<VetorDaFoto> $vetores
     *
     * @return array{vetores: int, pessoas: int, assinatura: string}
     *
     * @throws MotorIndisponivel
     */
    public function adicionarAoIndice(array $vetores): array;

    /**
     * Retira do índice as fotos de uma pessoa e/ou as fotos indicadas.
     *
     * @param list<int> $fotos
     *
     * @return array{removidos: int, vetores: int, pessoas: int, assinatura: string}
     *
     * @throws MotorIndisponivel
     */
    public function removerDoIndice(?int $pessoaId, array $fotos = []): array;
}

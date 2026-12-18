<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Reconhecimento\MotorIndisponivel;
use App\Reconhecimento\MotorReconhecimento;
use App\Services\IndiceFacialService;

/**
 * Motor em memória para os testes: guarda o índice como o serviço facial guardaria.
 */
final class MotorFalso implements MotorReconhecimento
{
    public string $modelo = 'SFace 2021dec';
    public bool $foraDoAr = false;

    /** @var array<int, array{foto_id: int, pessoa_id: int, modelo: string, vetor: string}> */
    public array $indice = [];

    /** @var list<string> */
    public array $chamadas = [];

    public function situacao(): array
    {
        $this->registrar('situacao');

        return ['modelo' => $this->modelo, 'indice' => $this->situacaoDoIndice()];
    }

    public function analisar(string $imagem): array
    {
        $this->registrar('analisar');

        return [
            'rostos'    => 1,
            'rosto'     => null,
            'qualidade' => null,
            'modelo'    => $this->modelo,
            'vetor'     => str_repeat("\0", 512),
            'tempos'    => ['total' => 1.0, 'chamada' => 2.0],
        ];
    }

    public function identificar(string $imagem, int $quantidade = 3): array
    {
        $this->registrar('identificar');

        return [
            'rostos'     => 1,
            'rosto'      => null,
            'qualidade'  => null,
            'modelo'     => $this->modelo,
            'candidatos' => [],
            'tempos'     => ['total' => 1.0, 'chamada' => 2.0],
        ];
    }

    public function substituirIndice(array $vetores): array
    {
        $this->registrar('substituirIndice');
        $this->indice = array_column($vetores, null, 'foto_id');

        return $this->situacaoDoIndice();
    }

    public function adicionarAoIndice(array $vetores): array
    {
        $this->registrar('adicionarAoIndice');
        $this->indice = array_replace($this->indice, array_column($vetores, null, 'foto_id'));

        return $this->situacaoDoIndice();
    }

    public function removerDoIndice(?int $pessoaId, array $fotos = []): array
    {
        $this->registrar('removerDoIndice');
        $antes = count($this->indice);
        $this->indice = array_filter(
            $this->indice,
            static fn (array $vetor): bool => $vetor['pessoa_id'] !== $pessoaId
                && ! in_array($vetor['foto_id'], $fotos, true),
        );

        return ['removidos' => $antes - count($this->indice)] + $this->situacaoDoIndice();
    }

    private function registrar(string $chamada): void
    {
        if ($this->foraDoAr) {
            throw new MotorIndisponivel('Motor falso fora do ar.');
        }

        $this->chamadas[] = $chamada;
    }

    /**
     * @return array{vetores: int, pessoas: int, assinatura: string}
     */
    private function situacaoDoIndice(): array
    {
        return [
            'vetores'    => count($this->indice),
            'pessoas'    => count(array_unique(array_column($this->indice, 'pessoa_id'))),
            'assinatura' => IndiceFacialService::assinatura(array_keys($this->indice)),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Reconhecimento;

use CodeIgniter\HTTP\CURLRequest;
use CodeIgniter\HTTP\Exceptions\HTTPException;
use CodeIgniter\HTTP\ResponseInterface;
use Config\ServicoFacial;

/**
 * Motor de reconhecimento pelo serviço facial próprio (servico-facial/, FastAPI em 127.0.0.1).
 *
 * Toda chamada tem tempo limite curto e devolve os tempos de cada etapa. A imagem só passa
 * pela memória: nada é gravado aqui.
 *
 * @phpstan-import-type Situacao from MotorReconhecimento
 * @phpstan-import-type Analise from MotorReconhecimento
 * @phpstan-import-type Identificacao from MotorReconhecimento
 * @phpstan-import-type VetorDaFoto from MotorReconhecimento
 */
final class MotorServicoFacial implements MotorReconhecimento
{
    /** Dimensões do vetor do SFace; cada uma é um float32. */
    public const DIMENSOES = 128;

    public function __construct(
        private readonly ServicoFacial $configuracao,
        private readonly CURLRequest $cliente,
    ) {
    }

    public function situacao(): array
    {
        $resposta = $this->chamar('GET', '/saude', [], $this->configuracao->tempoLimite);
        $corpo    = $resposta['corpo'];

        if (! is_string($corpo['modelos']['reconhecimento'] ?? null) || ! is_array($corpo['indice'] ?? null)) {
            throw new MotorIndisponivel('Resposta de /saude sem modelo ou índice.');
        }

        return ['modelo' => $corpo['modelos']['reconhecimento'], 'indice' => $this->situacaoDoIndice($corpo['indice'])];
    }

    public function analisar(string $imagem): array
    {
        $resposta = $this->enviarImagem('/analisar', $imagem);
        $corpo    = $resposta['corpo'];
        $vetor    = null;

        if (is_string($corpo['vetor'] ?? null)) {
            $vetor = base64_decode($corpo['vetor'], true);

            if ($vetor === false || strlen($vetor) !== self::DIMENSOES * 4) {
                throw new MotorIndisponivel('Vetor devolvido por /analisar com tamanho inesperado.');
            }
        }

        return $this->camposDoRosto($corpo) + [
            'vetor'  => $vetor,
            'tempos' => $this->tempos($corpo, $resposta['chamada']),
        ];
    }

    public function identificar(string $imagem, int $quantidade = 3): array
    {
        $quantidade = max(1, min(10, $quantidade));
        $resposta   = $this->enviarImagem('/identificar?quantidade=' . $quantidade, $imagem);
        $corpo      = $resposta['corpo'];
        $candidatos = [];

        foreach ((array) ($corpo['candidatos'] ?? []) as $candidato) {
            $candidatos[] = [
                'pessoa_id'    => (int) $candidato['pessoa_id'],
                'foto_id'      => (int) $candidato['foto_id'],
                'similaridade' => (float) $candidato['similaridade'],
            ];
        }

        return $this->camposDoRosto($corpo) + [
            'candidatos' => $candidatos,
            'tempos'     => $this->tempos($corpo, $resposta['chamada']),
        ];
    }

    public function substituirIndice(array $vetores): array
    {
        return $this->enviarVetores('/indice/substituir', $vetores, $this->configuracao->tempoLimiteIndice);
    }

    public function adicionarAoIndice(array $vetores): array
    {
        return $this->enviarVetores('/indice/adicionar', $vetores, $this->configuracao->tempoLimite);
    }

    public function removerDoIndice(?int $pessoaId, array $fotos = []): array
    {
        $resposta = $this->chamar(
            'POST',
            '/indice/remover',
            ['json' => ['pessoa_id' => $pessoaId, 'fotos' => array_values($fotos)]],
            $this->configuracao->tempoLimite,
        );

        return ['removidos' => (int) ($resposta['corpo']['removidos'] ?? 0)]
            + $this->situacaoDoIndice($resposta['corpo']);
    }

    /**
     * @param list<VetorDaFoto> $vetores
     *
     * @return array{vetores: int, pessoas: int, assinatura: string}
     */
    private function enviarVetores(string $rota, array $vetores, float $tempoLimite): array
    {
        $itens = array_map(static fn (array $vetor): array => [
            'foto_id'   => $vetor['foto_id'],
            'pessoa_id' => $vetor['pessoa_id'],
            'modelo'    => $vetor['modelo'],
            'vetor'     => base64_encode($vetor['vetor']),
        ], $vetores);

        $resposta = $this->chamar('POST', $rota, ['json' => ['vetores' => $itens]], $tempoLimite);

        return $this->situacaoDoIndice($resposta['corpo']);
    }

    /**
     * @return array{corpo: array<string, mixed>, chamada: float}
     */
    private function enviarImagem(string $rota, string $imagem): array
    {
        $tipo = match (true) {
            str_starts_with($imagem, "\xFF\xD8\xFF")        => 'image/jpeg',
            str_starts_with($imagem, "\x89PNG\r\n\x1A\n") => 'image/png',
            default                                        => throw new ImagemRecusada(
                'FORMATO_INVALIDO',
                'Envie uma imagem JPEG ou PNG.',
                415,
            ),
        };

        return $this->chamar('POST', $rota, [
            'headers' => ['Content-Type' => $tipo],
            'body'    => $imagem,
        ], $this->configuracao->tempoLimite, true);
    }

    /**
     * @param array<string, mixed> $opcoes
     *
     * @return array{corpo: array<string, mixed>, chamada: float}
     */
    private function chamar(
        string $metodo,
        string $rota,
        array $opcoes,
        float $tempoLimite,
        bool $rotaDeImagem = false,
    ): array {
        $opcoes['headers'] = ($opcoes['headers'] ?? []) + [
            'X-Chave-Servico' => $this->configuracao->chave,
            'Accept'          => 'application/json',
        ];
        $opcoes += [
            'timeout'         => $tempoLimite,
            'connect_timeout' => $this->configuracao->tempoLimiteConexao,
            'http_errors'     => false,
        ];

        $inicio = hrtime(true);

        try {
            $resposta = $this->cliente->request($metodo, rtrim($this->configuracao->endereco, '/') . $rota, $opcoes);
        } catch (HTTPException $erro) {
            $mensagem = 'Serviço facial sem resposta em ' . $rota . ': ' . $erro->getMessage();

            throw new MotorIndisponivel($mensagem, 0, $erro);
        }

        $chamada = round((hrtime(true) - $inicio) / 1e6, 2);

        return ['corpo' => $this->conferirResposta($resposta, $rota, $rotaDeImagem), 'chamada' => $chamada];
    }

    /**
     * Só nas rotas de imagem a recusa (413, 415, 422) é da imagem; nas do índice, é erro do app.
     *
     * @return array<string, mixed>
     */
    private function conferirResposta(ResponseInterface $resposta, string $rota, bool $rotaDeImagem): array
    {
        $status = $resposta->getStatusCode();
        $corpo  = json_decode((string) $resposta->getBody(), true);
        $corpo  = is_array($corpo) ? $corpo : [];

        if ($status === 200) {
            return $corpo;
        }

        $detalhe = is_array($corpo['detail'] ?? null) ? $corpo['detail'] : [];

        $codigo  = is_string($detalhe['codigo'] ?? null) ? $detalhe['codigo'] : null;

        if ($rotaDeImagem && $codigo !== null && in_array($status, [413, 415, 422], true)) {
            $mensagem = is_string($detalhe['mensagem'] ?? null) ? $detalhe['mensagem'] : 'Imagem recusada.';

            throw new ImagemRecusada($codigo, $mensagem, $status);
        }

        throw new MotorIndisponivel(sprintf('Serviço facial respondeu %d %s em %s.', $status, $codigo ?? '', $rota));
    }

    /**
     * @param array<string, mixed> $corpo
     *
     * @return array{rostos: int, rosto: mixed, qualidade: mixed, modelo: string}
     */
    private function camposDoRosto(array $corpo): array
    {
        return [
            'rostos'    => (int) ($corpo['rostos'] ?? 0),
            'rosto'     => $corpo['rosto'] ?? null,
            'qualidade' => $corpo['qualidade'] ?? null,
            'modelo'    => (string) ($corpo['modelo'] ?? ''),
        ];
    }

    /**
     * Tempos do serviço, mais o da chamada inteira medido no PHP.
     *
     * @param array<string, mixed> $corpo
     *
     * @return array<string, float>
     */
    private function tempos(array $corpo, float $chamada): array
    {
        $tempos = array_map('floatval', (array) ($corpo['tempos'] ?? []));

        return $tempos + ['chamada' => $chamada];
    }

    /**
     * @param array<string, mixed> $indice
     *
     * @return array{vetores: int, pessoas: int, assinatura: string}
     */
    private function situacaoDoIndice(array $indice): array
    {
        return [
            'vetores'    => (int) ($indice['vetores'] ?? 0),
            'pessoas'    => (int) ($indice['pessoas'] ?? 0),
            'assinatura' => (string) ($indice['assinatura'] ?? ''),
        ];
    }
}

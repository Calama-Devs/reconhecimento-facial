<?php

declare(strict_types=1);

namespace App\Services;

use App\Reconhecimento\MotorIndisponivel;
use App\Reconhecimento\MotorReconhecimento;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;

/**
 * Mantém o índice em memória do motor igual ao banco.
 *
 * O serviço facial não acessa o banco: sobe com o índice vazio e o app o preenche. Entram as
 * fotos ativas, do modelo em uso no motor, de pessoas ativas e não excluídas. A conferência
 * usa a mesma assinatura do serviço: SHA-256 dos ids das fotos em ordem crescente, separados
 * por vírgula.
 *
 * @phpstan-import-type VetorDaFoto from MotorReconhecimento
 */
final class IndiceFacialService
{
    /** Chave do cache que marca o índice como conferido há pouco. */
    public const CHAVE_CONFERENCIA = 'indice_facial_conferido';

    private const BYTES_DO_VETOR = 128 * 4;

    public function __construct(
        private readonly MotorReconhecimento $motor,
        private readonly BaseConnection $banco,
    ) {
    }

    /**
     * Envia os vetores ao motor se o índice dele não bater com o banco (ou sempre, com $forcar).
     *
     * @return array{
     *     sucesso: bool, tipo: string, codigo: string, mensagem: string,
     *     vetores: int, pessoas: int, outroModelo: int, invalidos: int
     * }
     */
    public function sincronizar(bool $forcar = false): array
    {
        $contagem = ['vetores' => 0, 'pessoas' => 0, 'outroModelo' => 0, 'invalidos' => 0];

        try {
            $situacao = $this->motor->situacao();
            $modelo   = $situacao['modelo'];
            $ativos   = $this->vetoresAtivos($modelo);
            $esperado = $this->situacaoDe($ativos['vetores']);
            $contagem = [
                'vetores'     => $esperado['vetores'],
                'pessoas'     => $esperado['pessoas'],
                'outroModelo' => $this->contarFotosDeOutroModelo($modelo),
                'invalidos'   => $ativos['invalidos'],
            ];

            if (! $forcar && $situacao['indice']['assinatura'] === $esperado['assinatura']) {
                return $this->resultado(true, 'JA_SINCRONIZADO', 'O índice já está igual ao banco.') + $contagem;
            }

            $recebido = $this->motor->substituirIndice($ativos['vetores']);
        } catch (MotorIndisponivel $erro) {
            log_message('error', 'Sincronização do índice facial: {mensagem}', ['mensagem' => $erro->getMessage()]);

            return $this->resultado(false, 'SERVICO_INDISPONIVEL', 'O serviço facial não respondeu.') + $contagem;
        }

        if ($recebido['assinatura'] !== $esperado['assinatura']) {
            log_message('error', 'Sincronização do índice facial: assinatura diferente depois do envio.');

            return $this->resultado(false, 'INDICE_DIVERGENTE', 'O índice ficou diferente do banco.') + $contagem;
        }

        log_message('info', 'Índice facial sincronizado: {vetores} vetores.', ['vetores' => $esperado['vetores']]);

        return $this->resultado(true, 'SINCRONIZADO', 'Índice enviado ao serviço facial.') + $contagem;
    }

    /**
     * Confere o índice no máximo uma vez a cada $intervalo segundos (o serviço pode ter reiniciado
     * vazio). Falha só vai para o log: quem chamou segue, e a identificação mostra o erro do motor.
     */
    public function conferirDeTempoEmTempo(int $intervalo): void
    {
        $cache = cache();

        if ($cache->get(self::CHAVE_CONFERENCIA) !== null) {
            return;
        }

        $resultado = $this->sincronizar();

        if ($resultado['sucesso']) {
            $cache->save(self::CHAVE_CONFERENCIA, time(), $intervalo);
        }
    }

    /**
     * @param list<int> $fotoIds
     */
    public static function assinatura(array $fotoIds): string
    {
        sort($fotoIds, SORT_NUMERIC);

        return hash('sha256', implode(',', $fotoIds));
    }

    /**
     * Vetores que devem estar no índice. Vetor com tamanho errado fica de fora e é contado.
     *
     * @return array{vetores: list<VetorDaFoto>, invalidos: int}
     */
    private function vetoresAtivos(string $modelo): array
    {
        $linhas = $this->consultaDasFotosAtivas()
            ->select('f.id, f.pessoa_id, f.modelo, f.vetor')
            ->where('f.modelo', $modelo)
            ->orderBy('f.id')
            ->get()
            ->getResultArray();

        $vetores   = [];
        $invalidos = 0;

        foreach ($linhas as $linha) {
            if (strlen((string) $linha['vetor']) !== self::BYTES_DO_VETOR) {
                $invalidos++;

                continue;
            }

            $vetores[] = [
                'foto_id'   => (int) $linha['id'],
                'pessoa_id' => (int) $linha['pessoa_id'],
                'modelo'    => (string) $linha['modelo'],
                'vetor'     => (string) $linha['vetor'],
            ];
        }

        if ($invalidos > 0) {
            log_message('warning', 'Índice facial: {quantidade} fotos com vetor inválido ficaram de fora.', [
                'quantidade' => $invalidos,
            ]);
        }

        return ['vetores' => $vetores, 'invalidos' => $invalidos];
    }

    /**
     * Fotos ativas gravadas com outro modelo: precisam ser reprocessadas para entrar no índice.
     */
    private function contarFotosDeOutroModelo(string $modelo): int
    {
        return $this->consultaDasFotosAtivas()->where('f.modelo !=', $modelo)->countAllResults();
    }

    private function consultaDasFotosAtivas(): BaseBuilder
    {
        return $this->banco->table('fotos_faciais f')
            ->join('pessoas p', 'p.id = f.pessoa_id')
            ->where('f.ativa', 1)
            ->where('p.situacao', 'ativa')
            ->where('p.deleted_at', null);
    }

    /**
     * @param list<VetorDaFoto> $vetores
     *
     * @return array{vetores: int, pessoas: int, assinatura: string}
     */
    private function situacaoDe(array $vetores): array
    {
        return [
            'vetores'    => count($vetores),
            'pessoas'    => count(array_unique(array_column($vetores, 'pessoa_id'))),
            'assinatura' => self::assinatura(array_column($vetores, 'foto_id')),
        ];
    }

    /**
     * Falha aqui é sempre do serviço ou do ambiente, nunca do usuário: tipo "inesperado".
     *
     * @return array{sucesso: bool, tipo: string, codigo: string, mensagem: string}
     */
    private function resultado(bool $sucesso, string $codigo, string $mensagem): array
    {
        return [
            'sucesso'  => $sucesso,
            'tipo'     => $sucesso ? 'sucesso' : 'inesperado',
            'codigo'   => $codigo,
            'mensagem' => $mensagem,
        ];
    }
}

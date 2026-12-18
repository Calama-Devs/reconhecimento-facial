<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CadeiaAuditoriaModel;
use App\Models\EventoAuditoriaModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\HTTP\IncomingRequest;
use Config\Auditoria;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Throwable;

/**
 * Registro de auditoria só de inclusão, no formato do PlanIFica Hub, com encadeamento de hash.
 *
 * Cada evento guarda o hash do anterior (hash_anterior) e o próprio hash, um HMAC-SHA256 de todos
 * os campos com a chave auditoria.chave do .env. Alterar ou apagar um evento quebra a cadeia, e
 * verificarCadeia() acusa. A ponta da cadeia também guarda quantos eventos existem, para acusar
 * exclusões no fim. No banco, gatilhos recusam UPDATE e DELETE nos eventos.
 *
 * O registro entra na transação de quem chama, se houver; senão, abre uma só para ele.
 * Se a gravação falhar, lança exceção: quem chamou deve desfazer a operação.
 */
final class AuditoriaService
{
    public const HASH_INICIAL = '0000000000000000000000000000000000000000000000000000000000000000';

    /** Campos que entram no hash, nesta ordem. Mudar a ordem invalida a cadeia existente. */
    private const CAMPOS_DO_HASH = [
        'modulo', 'usuario_id', 'dispositivo_id', 'acao', 'entidade_tipo', 'entidade_id',
        'descricao', 'resultado', 'ip', 'agente', 'created_at', 'hash_anterior',
    ];

    private const TAMANHO_AGENTE   = 255;
    private const LOTE_VERIFICACAO = 1000;
    private const BYTES_MINIMOS    = 32;

    /** Mensagens da verificação, por código. */
    private const MENSAGENS = [
        'CADEIA_INTEGRA'   => 'A cadeia de auditoria está íntegra.',
        'CADEIA_QUEBRADA'  => 'Um evento não aponta para o anterior: houve exclusão ou inserção fora da ordem.',
        'EVENTO_ALTERADO'  => 'O conteúdo de um evento não confere com o hash dele.',
        'PONTA_DIVERGENTE' => 'O último evento ou a quantidade de eventos não confere com a ponta da cadeia: '
            . 'eventos podem ter sido apagados.',
        'CHAVE_INVALIDA'   => 'A chave da auditoria (auditoria.chave no .env) está ausente ou inválida.',
    ];

    private readonly EventoAuditoriaModel $eventos;
    private readonly CadeiaAuditoriaModel $cadeia;
    private readonly BaseConnection $banco;
    private readonly string $chaveHex;

    public function __construct(
        ?EventoAuditoriaModel $eventos = null,
        ?CadeiaAuditoriaModel $cadeia = null,
        ?BaseConnection $banco = null,
        ?Auditoria $configuracao = null,
    ) {
        $this->eventos  = $eventos ?? model(EventoAuditoriaModel::class);
        $this->cadeia   = $cadeia ?? model(CadeiaAuditoriaModel::class);
        $this->banco    = $banco ?? Database::connect();
        $this->chaveHex = ($configuracao ?? config(Auditoria::class))->chave;
    }

    /**
     * Grava um evento. Campos obrigatórios: modulo, acao, entidade_tipo, descricao e resultado
     * (concluida, recusada ou erro). usuario_id, ip e agente vêm da requisição quando omitidos.
     *
     * @param array<string, int|string|null> $evento
     *
     * @return array<string, string|null> O evento como foi gravado.
     */
    public function registrar(array $evento): array
    {
        $evento = $this->completar($evento);
        $chave  = $this->chave() ?? throw new RuntimeException(self::MENSAGENS['CHAVE_INVALIDA']);

        $this->banco->transBegin();

        try {
            $ponta                   = $this->cadeia->travarPonta();
            $evento['hash_anterior'] = $ponta['ultimo_hash'];
            $evento['hash']          = $this->calcularHash($evento, $chave);

            if ($this->eventos->insert($evento) === false) {
                throw new RuntimeException('Evento de auditoria inválido: ' . implode(' ', $this->eventos->errors()));
            }

            $this->cadeia->avancarPonta($evento['hash'], $ponta['quantidade'] + 1);
            $this->banco->transCommit();
        } catch (Throwable $erro) {
            $this->banco->transRollback();

            throw $erro;
        }

        return $evento;
    }

    /**
     * Confere a cadeia inteira: cada evento aponta para o anterior, o hash de cada um
     * bate com o conteúdo, e o último hash e a quantidade batem com a ponta guardada.
     *
     * @return array{sucesso: bool, tipo: string, codigo: string, mensagem: string, eventos: int, evento_id: int|null}
     */
    public function verificarCadeia(): array
    {
        $chave = $this->chave();

        if ($chave === null) {
            return $this->resultadoVerificacao('CHAVE_INVALIDA', 0, null);
        }

        $anterior = self::HASH_INICIAL;
        $total    = 0;
        $ultimoId = 0;

        do {
            $lote = $this->eventos
                ->where('id >', $ultimoId)
                ->orderBy('id', 'ASC')
                ->findAll(self::LOTE_VERIFICACAO);

            foreach ($lote as $evento) {
                $ultimoId = (int) $evento['id'];

                if ($evento['hash_anterior'] !== $anterior) {
                    return $this->resultadoVerificacao('CADEIA_QUEBRADA', $total, $ultimoId);
                }

                if (! hash_equals($this->calcularHash($evento, $chave), (string) $evento['hash'])) {
                    return $this->resultadoVerificacao('EVENTO_ALTERADO', $total, $ultimoId);
                }

                $anterior = (string) $evento['hash'];
                $total++;
            }
        } while (count($lote) === self::LOTE_VERIFICACAO);

        $ponta = $this->cadeia->lerPonta();

        if ($ponta === null || $ponta['ultimo_hash'] !== $anterior || $ponta['quantidade'] !== $total) {
            return $this->resultadoVerificacao('PONTA_DIVERGENTE', $total, null);
        }

        return $this->resultadoVerificacao('CADEIA_INTEGRA', $total, null);
    }

    /**
     * HMAC-SHA256 dos campos do evento, em ordem fixa.
     *
     * @param array<string, mixed> $evento
     * @param string               $chave  A chave em bytes (veja chave()).
     */
    public function calcularHash(array $evento, string $chave): string
    {
        $campos = [];

        foreach (self::CAMPOS_DO_HASH as $campo) {
            $valor          = $evento[$campo] ?? null;
            $campos[$campo] = $valor === null ? null : (string) $valor;
        }

        $json = json_encode($campos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return hash_hmac('sha256', $json, $chave);
    }

    /**
     * A chave do .env em bytes, ou null se estiver ausente, não for hexadecimal ou for curta.
     */
    public function chave(): ?string
    {
        $hex = trim($this->chaveHex);

        if ($hex === '' || ! ctype_xdigit($hex) || strlen($hex) % 2 !== 0) {
            return null;
        }

        $bytes = hex2bin($hex);

        return $bytes !== false && strlen($bytes) >= self::BYTES_MINIMOS ? $bytes : null;
    }

    /**
     * @param array<string, int|string|null> $evento
     *
     * @return array<string, string|null>
     */
    private function completar(array $evento): array
    {
        $requisicao = service('request');

        if (! array_key_exists('usuario_id', $evento)) {
            $evento['usuario_id'] = auth()->id();
        }

        if ($requisicao instanceof IncomingRequest) {
            $evento['ip'] ??= $requisicao->getIPAddress();
            $evento['agente'] ??= mb_substr($requisicao->getUserAgent()->getAgentString(), 0, self::TAMANHO_AGENTE);
        }

        $evento['created_at'] = $this->agora();

        $opcionais = ['dispositivo_id' => null, 'entidade_id' => null, 'ip' => null, 'agente' => null];
        $completo  = [];

        foreach (array_merge($opcionais, $evento) as $campo => $valor) {
            $completo[$campo] = $valor === null || $valor === '' ? null : (string) $valor;
        }

        return $completo;
    }

    private function agora(): string
    {
        $fuso = new DateTimeZone(config('App')->appTimezone);

        return (new DateTimeImmutable('now', $fuso))->format('Y-m-d H:i:s.u');
    }

    /**
     * @return array{sucesso: bool, tipo: string, codigo: string, mensagem: string, eventos: int, evento_id: int|null}
     */
    private function resultadoVerificacao(string $codigo, int $eventos, ?int $eventoId): array
    {
        $sucesso = $codigo === 'CADEIA_INTEGRA';

        return [
            'sucesso'   => $sucesso,
            'tipo'      => $sucesso ? 'sucesso' : ($codigo === 'CHAVE_INVALIDA' ? 'inesperado' : 'regra_negocio'),
            'codigo'    => $codigo,
            'mensagem'  => self::MENSAGENS[$codigo],
            'eventos'   => $eventos,
            'evento_id' => $eventoId,
        ];
    }
}

<?php

declare(strict_types=1);

namespace Tests\Database;

use App\Models\EventoAuditoriaModel;
use App\Services\AuditoriaService;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Auditoria;
use CodeIgniter\Test\DatabaseTestTrait;
use LogicException;
use RuntimeException;

/**
 * Auditoria só de inclusão com encadeamento de hash.
 *
 * @internal
 */
final class AuditoriaServiceTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $refresh   = true;
    protected $namespace = null;

    public function testRegistraEventoComHashEMicrossegundos(): void
    {
        $gravado = $this->auditoria()->registrar($this->evento());

        $linha = $this->db->table('eventos_auditoria')->get()->getRowArray();

        $this->assertSame(AuditoriaService::HASH_INICIAL, $linha['hash_anterior']);
        $this->assertSame($gravado['hash'], $linha['hash']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\.\d{6}$/', $linha['created_at']);
        $this->assertSame($linha['hash'], $this->auditoria()->calcularHash($linha, $this->auditoria()->chave()));
    }

    public function testCadaEventoApontaParaOAnterior(): void
    {
        $primeiro = $this->auditoria()->registrar($this->evento());
        $segundo  = $this->auditoria()->registrar($this->evento(['acao' => 'outra_acao']));

        $this->assertSame($primeiro['hash'], $segundo['hash_anterior']);
        $this->seeInDatabase('cadeias_auditoria', ['id' => 1, 'ultimo_hash' => $segundo['hash'], 'quantidade' => 2]);
    }

    public function testCadeiaIntegraPassaNaVerificacao(): void
    {
        foreach (range(1, 3) as $numero) {
            $this->auditoria()->registrar($this->evento(['entidade_id' => (string) $numero]));
        }

        $resultado = $this->auditoria()->verificarCadeia();

        $this->assertTrue($resultado['sucesso']);
        $this->assertSame('CADEIA_INTEGRA', $resultado['codigo']);
        $this->assertSame(3, $resultado['eventos']);
    }

    public function testVerificacaoAcusaEventoAlterado(): void
    {
        $this->registrarTres();
        $this->removerGatilhos();
        $this->db->table('eventos_auditoria')->where('id', 2)->update(['descricao' => 'Texto trocado.']);

        $resultado = $this->auditoria()->verificarCadeia();

        $this->assertFalse($resultado['sucesso']);
        $this->assertSame('EVENTO_ALTERADO', $resultado['codigo']);
        $this->assertSame(2, $resultado['evento_id']);
    }

    public function testVerificacaoAcusaEventoApagadoNoMeio(): void
    {
        $this->registrarTres();
        $this->removerGatilhos();
        $this->db->table('eventos_auditoria')->where('id', 2)->delete();

        $resultado = $this->auditoria()->verificarCadeia();

        $this->assertSame('CADEIA_QUEBRADA', $resultado['codigo']);
        $this->assertSame(3, $resultado['evento_id']);
    }

    public function testVerificacaoAcusaUltimoEventoApagado(): void
    {
        $this->registrarTres();
        $this->removerGatilhos();
        $this->db->table('eventos_auditoria')->where('id', 3)->delete();

        $this->assertSame('PONTA_DIVERGENTE', $this->auditoria()->verificarCadeia()['codigo']);
    }

    public function testVerificacaoAcusaFimApagadoMesmoComPontaAjustada(): void
    {
        $this->registrarTres();
        $segundo = $this->db->table('eventos_auditoria')->where('id', 2)->get()->getRowArray();
        $this->removerGatilhos();
        $this->db->table('eventos_auditoria')->where('id', 3)->delete();
        $this->db->table('cadeias_auditoria')->where('id', 1)->update(['ultimo_hash' => $segundo['hash']]);

        $this->assertSame('PONTA_DIVERGENTE', $this->auditoria()->verificarCadeia()['codigo']);
    }

    public function testBancoRecusaAlterarEvento(): void
    {
        $this->registrarTres();

        $this->expectException(DatabaseException::class);

        $this->db->table('eventos_auditoria')->where('id', 1)->update(['descricao' => 'Texto trocado.']);
    }

    public function testBancoRecusaApagarEvento(): void
    {
        $this->registrarTres();

        $this->expectException(DatabaseException::class);

        $this->db->table('eventos_auditoria')->where('id', 3)->delete();
    }

    public function testBancoRecusaVoltarAPontaDaCadeia(): void
    {
        $this->registrarTres();

        $this->expectException(DatabaseException::class);

        $this->db->table('cadeias_auditoria')->where('id', 1)
            ->update(['ultimo_hash' => AuditoriaService::HASH_INICIAL, 'quantidade' => 0]);
    }

    public function testHashDependeDaChave(): void
    {
        $evento = $this->auditoria()->registrar($this->evento());

        $this->assertNotSame($evento['hash'], $this->auditoria()->calcularHash($evento, str_repeat('x', 32)));
    }

    public function testSemChaveNaoRegistraEAVerificacaoAvisa(): void
    {
        $configuracao        = new Auditoria();
        $configuracao->chave = '';
        $semChave            = new AuditoriaService(null, null, null, $configuracao);

        $this->assertSame('CHAVE_INVALIDA', $semChave->verificarCadeia()['codigo']);

        $this->expectException(RuntimeException::class);

        $semChave->registrar($this->evento());
    }

    public function testEventoInvalidoNaoEntraNemMexeNaCadeia(): void
    {
        try {
            $this->auditoria()->registrar($this->evento(['resultado' => 'talvez']));
            $this->fail('Deveria recusar o resultado inválido.');
        } catch (RuntimeException) {
            // Esperado.
        }

        $this->seeNumRecords(0, 'eventos_auditoria', []);
        $this->seeInDatabase('cadeias_auditoria', ['id' => 1, 'ultimo_hash' => AuditoriaService::HASH_INICIAL]);
    }

    public function testEventoSomeQuandoAOperacaoEDesfeita(): void
    {
        $this->db->transBegin();
        $this->auditoria()->registrar($this->evento());
        $this->db->transRollback();

        $this->seeNumRecords(0, 'eventos_auditoria', []);
        $this->assertTrue($this->auditoria()->verificarCadeia()['sucesso']);
    }

    public function testModelNaoAlteraNemApagaEventos(): void
    {
        $this->registrarTres();
        $eventos = model(EventoAuditoriaModel::class);

        $this->expectException(LogicException::class);

        $eventos->update(1, ['descricao' => 'Texto trocado.']);
    }

    /**
     * Simula quem tem acesso total ao banco: remove os gatilhos para conseguir adulterar.
     */
    private function removerGatilhos(): void
    {
        $gatilhos = [
            'eventos_auditoria_impede_alteracao',
            'eventos_auditoria_impede_exclusao',
            'cadeias_auditoria_confere_avanco',
        ];

        foreach ($gatilhos as $nome) {
            $this->db->query('DROP TRIGGER IF EXISTS ' . $this->db->prefixTable($nome));
        }
    }

    private function registrarTres(): void
    {
        foreach (['primeira', 'segunda', 'terceira'] as $acao) {
            $this->auditoria()->registrar($this->evento(['acao' => $acao]));
        }
    }

    private function auditoria(): AuditoriaService
    {
        return new AuditoriaService();
    }

    /**
     * @param array<string, int|string|null> $alteracoes
     *
     * @return array<string, int|string|null>
     */
    private function evento(array $alteracoes = []): array
    {
        return array_merge([
            'modulo'        => 'testes',
            'usuario_id'    => null,
            'acao'          => 'registrar_teste',
            'entidade_tipo' => 'teste',
            'descricao'     => 'Evento de teste com acentuação.',
            'resultado'     => 'concluida',
        ], $alteracoes);
    }
}

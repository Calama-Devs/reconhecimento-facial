<?php

declare(strict_types=1);

namespace Tests\Database;

use App\Models\FotoFacialModel;
use App\Models\IdentificacaoModel;
use App\Models\PessoaModel;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;

/**
 * Regras guardadas no próprio banco: chaves únicas, chaves estrangeiras e o vetor em binário.
 *
 * @internal
 */
final class TabelasLaboratorioFacialTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $refresh   = true;
    protected $namespace = null;

    public function testMatriculaNaoSeRepeteNemComPessoaExcluida(): void
    {
        $pessoas = model(PessoaModel::class, false);
        $id      = $this->pessoa('2024101');
        $pessoas->delete($id);

        $this->expectException(DatabaseException::class);
        $this->pessoa('2024101');
    }

    public function testPessoaComFotoNaoPodeSerApagadaDeFato(): void
    {
        $id = $this->pessoa('2024102');
        $this->foto($id, random_bytes(512));

        $this->expectException(DatabaseException::class);
        model(PessoaModel::class, false)->delete($id, true);
    }

    public function testVetorBinarioVoltaIntacto(): void
    {
        $vetor  = random_bytes(512);
        $fotoId = $this->foto($this->pessoa('2024103'), $vetor);

        $foto = model(FotoFacialModel::class, false)->find($fotoId);

        $this->assertSame($vetor, $foto['vetor']);
        $this->assertSame(['nitidez' => 120.5], json_decode((string) $foto['qualidade'], true));
    }

    public function testIdentificacaoGuardaRegraEMedidas(): void
    {
        $pessoaId = $this->pessoa('2024104');

        model(IdentificacaoModel::class, false)->insert([
            'ocorrido_em'          => '2026-12-18 10:00:00.123',
            'origem'               => 'laboratorio',
            'pessoa_sugerida_id'   => $pessoaId,
            'similaridade'         => 0.8123,
            'similaridade_segunda' => 0.2011,
            'limiar'               => 0.363,
            'margem'               => 0.05,
            'decisao'              => 'reconhecida',
            'tempos'               => json_encode(['total' => 6.1]),
        ]);

        $this->seeInDatabase('identificacoes', ['pessoa_sugerida_id' => $pessoaId, 'similaridade' => '0.8123']);
    }

    private function pessoa(string $matricula): int
    {
        return (int) model(PessoaModel::class, false)->insert([
            'tipo'      => 'aluno',
            'nome'      => 'Pessoa de Teste',
            'matricula' => $matricula,
            'situacao'  => 'ativa',
        ]);
    }

    private function foto(int $pessoaId, string $vetor): int
    {
        return (int) model(FotoFacialModel::class, false)->insert([
            'pessoa_id'   => $pessoaId,
            'arquivo'     => bin2hex(random_bytes(16)) . '.bin',
            'hash_sha256' => hash('sha256', 'x'),
            'origem'      => 'webcam',
            'qualidade'   => json_encode(['nitidez' => 120.5]),
            'modelo'      => 'SFace 2021dec',
            'vetor'       => $vetor,
            'ativa'       => 1,
        ]);
    }
}

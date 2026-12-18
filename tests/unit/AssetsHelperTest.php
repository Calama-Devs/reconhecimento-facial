<?php

declare(strict_types=1);

namespace Tests\Unit;

use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class AssetsHelperTest extends CIUnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        helper('assets');
    }

    public function testAcrescentaDataDeModificacaoDoArquivo(): void
    {
        $versao = filemtime(FCPATH . 'assets/js/misc.js');

        $this->assertSame(base_url('assets/js/misc.js') . '?v=' . $versao, asset_versionado('js/misc.js'));
    }

    public function testAceitaCaminhoComBarraInicial(): void
    {
        $this->assertSame(asset_versionado('js/misc.js'), asset_versionado('/js/misc.js'));
    }

    public function testArquivoInexistenteRecebeVersaoZero(): void
    {
        $this->assertSame(base_url('assets/js/nao-existe.js') . '?v=0', asset_versionado('js/nao-existe.js'));
    }
}

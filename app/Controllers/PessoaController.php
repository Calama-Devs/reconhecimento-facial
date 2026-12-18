<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\PessoaModel;
use App\Services\PessoaService;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\Shield\Entities\User;
use LogicException;

/**
 * Pessoas do campus. Permissões nas rotas (pessoas.consultar e pessoas.editar) e de novo no Service.
 */
final class PessoaController extends BaseController
{
    private const POR_PAGINA = 25;

    public function index(): string
    {
        $filtros = [
            'pesquisa' => trim((string) $this->request->getGet('pesquisa')),
            'tipo'     => trim((string) $this->request->getGet('tipo')),
            'situacao' => trim((string) $this->request->getGet('situacao')),
        ];

        $valido    = $this->validateData($filtros, 'filtrosPessoas');
        $aplicados = $valido ? array_filter($filtros, static fn (string $valor): bool => $valor !== '') : [];

        $lista = service('pessoas')->listarPessoas($aplicados, self::POR_PAGINA);

        return view('pessoa/index', [
            'pessoas'    => $lista['pessoas'],
            'paginador'  => $lista['paginador'],
            'filtros'    => $filtros,
            'situacao'   => $aplicados['situacao'] ?? 'ativa',
            'situacoes'  => PessoaService::SITUACOES_FILTRO,
            'tipos'      => PessoaModel::TIPOS,
            'erros'      => $valido ? [] : $this->validator->getErrors(),
            'podeEditar'        => $this->contaLogada()->can('pessoas.editar'),
            'podeCadastrarRosto' => $this->contaLogada()->can('faces.cadastrar'),
            'podeVerFotos'       => $this->contaLogada()->can('faces.consultar'),
        ]);
    }

    public function nova(): string
    {
        return view('pessoa/nova', ['tipos' => $this->tiposDoFormulario()]);
    }

    public function criar(): RedirectResponse
    {
        $dados = $this->dadosDoFormulario(0);

        if (! $this->validateData($dados, $this->regras($dados['tipo'], false))) {
            return redirect()->route('pessoas.nova')->withInput()->with('errors', $this->validator->getErrors());
        }

        $resultado = service('pessoas')->criarPessoa($this->contaLogada(), $dados);

        if (! $resultado['sucesso']) {
            return redirect()->route('pessoas.nova')->withInput()->with('error', $resultado['mensagem']);
        }

        return redirect()->route('pessoas.index')->with('success', $resultado['mensagem']);
    }

    public function editar(int $pessoaId): string
    {
        return view('pessoa/editar', [
            'pessoa'      => $this->pessoaOu404($pessoaId),
            'tipos'       => $this->tiposDoFormulario(),
            'situacoes'   => PessoaModel::SITUACOES,
            'podeExcluir' => $this->contaLogada()->can('faces.excluir'),
            'fotos'       => service('rostos')->contarFotos($pessoaId),
        ]);
    }

    public function excluir(int $pessoaId): RedirectResponse
    {
        $this->pessoaOu404($pessoaId);

        $resultado = service('fotosFaciais')->excluirPessoa($this->contaLogada(), $pessoaId);

        if (! $resultado['sucesso']) {
            return redirect()->route('pessoas.editar', [$pessoaId])->with('error', $resultado['mensagem']);
        }

        return redirect()->route('pessoas.index')->with('success', $resultado['mensagem']);
    }

    public function atualizar(int $pessoaId): RedirectResponse
    {
        $this->pessoaOu404($pessoaId);
        $dados = $this->dadosDoFormulario($pessoaId);

        if (! $this->validateData($dados, $this->regras($dados['tipo'], true))) {
            return redirect()->route('pessoas.editar', [$pessoaId])
                ->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        $resultado = service('pessoas')->alterarPessoa($this->contaLogada(), $pessoaId, $dados);
        $chave     = $resultado['sucesso'] ? 'success' : 'error';

        return redirect()->route('pessoas.editar', [$pessoaId])->with($chave, $resultado['mensagem']);
    }

    /**
     * @return array{id: string, tipo: string, nome: string, matricula: string, siape: string, situacao: string}
     */
    private function dadosDoFormulario(int $pessoaId): array
    {
        return [
            'id'        => (string) $pessoaId,
            'tipo'      => trim((string) $this->request->getPost('tipo')),
            'nome'      => (string) preg_replace('/\s+/u', ' ', trim((string) $this->request->getPost('nome'))),
            'matricula' => mb_strtoupper(trim((string) $this->request->getPost('matricula'))),
            'siape'     => trim((string) $this->request->getPost('siape')),
            'situacao'  => trim((string) $this->request->getPost('situacao')),
        ];
    }

    /**
     * Regras comuns, mais as do campo-chave do tipo escolhido e, na edição, a situação.
     *
     * @return array<string, mixed>
     */
    private function regras(string $tipo, bool $edicao): array
    {
        $validacao = config('Validation');
        $regras    = $validacao->pessoa;

        if ($edicao) {
            $regras += $validacao->pessoaSituacao;
        }

        $chave = PessoaService::CHAVE_POR_TIPO[$tipo] ?? null;

        if ($chave === 'matricula') {
            $regras += $validacao->pessoaMatricula;
        } elseif ($chave === 'siape') {
            $regras += $validacao->pessoaSiape;
        }

        return $regras;
    }

    /**
     * @return array<string, string>
     */
    private function tiposDoFormulario(): array
    {
        return array_intersect_key(PessoaModel::TIPOS, PessoaService::CHAVE_POR_TIPO);
    }

    /**
     * @return array<string, mixed>
     */
    private function pessoaOu404(int $pessoaId): array
    {
        return service('pessoas')->buscarPessoa($pessoaId) ?? throw PageNotFoundException::forPageNotFound();
    }

    private function contaLogada(): User
    {
        $conta = auth()->user();

        if ($conta === null) {
            throw new LogicException('Rota de pessoas sem login.');
        }

        return $conta;
    }
}

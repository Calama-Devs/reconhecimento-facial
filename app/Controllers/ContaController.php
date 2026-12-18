<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\ContaService;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\Shield\Entities\User;
use LogicException;

/**
 * Contas de usuário. As permissões são conferidas nas rotas (contas.*) e de novo no Service.
 */
final class ContaController extends BaseController
{
    private const POR_PAGINA = 25;

    public function index(): string
    {
        $filtros = [
            'pesquisa' => trim((string) $this->request->getGet('pesquisa')),
            'situacao' => trim((string) $this->request->getGet('situacao')),
        ];

        $valido    = $this->validateData($filtros, 'filtrosContas');
        $aplicados = $valido ? array_filter($filtros, static fn (string $valor): bool => $valor !== '') : [];

        $lista = service('contas')->listarContas($aplicados, self::POR_PAGINA);

        return view('conta/index', [
            'contas'          => $lista['contas'],
            'paginador'       => $lista['paginador'],
            'filtros'         => $filtros,
            'situacao'        => $aplicados['situacao'] ?? 'ativas',
            'situacoes'       => ContaService::SITUACOES,
            'erros'           => $valido ? [] : $this->validator->getErrors(),
            'podeCriar'       => $this->contaLogada()->can('contas.criar'),
            'podeAdministrar' => $this->contaLogada()->can('acessos.administrar'),
        ]);
    }

    public function nova(): string
    {
        return view('conta/nova');
    }

    /**
     * Mostra a senha temporária na própria resposta, sem redirecionar: assim ela não passa
     * pela sessão (gravada no banco) e não fica em cache.
     */
    public function criar(): RedirectResponse|string
    {
        $dados = [
            'username' => mb_strtolower(trim((string) $this->request->getPost('username'))),
            'email'    => mb_strtolower(trim((string) $this->request->getPost('email'))),
        ];

        if (! $this->validateData($dados, 'contaNova')) {
            return redirect()->route('contas.nova')->withInput()->with('errors', $this->validator->getErrors());
        }

        $resultado = service('contas')->criarConta($this->contaLogada(), $dados);

        if (! $resultado['sucesso']) {
            return redirect()->route('contas.nova')->withInput()->with('error', $resultado['mensagem']);
        }

        $this->response->setHeader('Cache-Control', 'no-store');

        return view('conta/senha_temporaria', [
            'titulo'          => 'Conta criada',
            'frase'           => 'Conta criada:',
            'username'        => $dados['username'],
            'senhaTemporaria' => $resultado['senhaTemporaria'] ?? '',
        ]);
    }

    private function contaLogada(): User
    {
        $conta = auth()->user();

        if ($conta === null) {
            throw new LogicException('Rota de contas sem login.');
        }

        return $conta;
    }
}

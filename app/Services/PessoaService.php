<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\PessoaModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Shield\Entities\User;
use Throwable;

/**
 * Cadastro de pessoas do campus. Cada criação ou alteração entra na auditoria, na mesma transação,
 * e a descrição nunca traz nome, matrícula ou SIAPE.
 *
 * Nesta fase o formulário cadastra alunos (chave: matrícula) e servidores (chave: SIAPE).
 * Visitantes esperam a definição do documento.
 */
final class PessoaService
{
    private const MODULO = 'pessoas';

    /** Tipos aceitos no formulário e o campo-chave de cada um. */
    public const CHAVE_POR_TIPO = [
        'aluno'    => 'matricula',
        'servidor' => 'siape',
    ];

    public const SITUACOES_FILTRO = ['ativa' => 'Ativas', 'inativa' => 'Inativas', 'todas' => 'Todas'];

    private const CAMPOS_EDITAVEIS = [
        'tipo'      => 'tipo',
        'nome'      => 'nome',
        'matricula' => 'matrícula',
        'siape'     => 'SIAPE',
        'situacao'  => 'situação',
    ];

    public function __construct(
        private readonly AuditoriaService $auditoria,
        private readonly BaseConnection $banco,
    ) {
    }

    /**
     * Uma página de pessoas, por nome.
     *
     * @param array{pesquisa?: string, tipo?: string, situacao?: string} $filtros Já validados.
     *
     * @return array{pessoas: list<array<string, mixed>>, paginador: \CodeIgniter\Pager\Pager}
     */
    public function listarPessoas(array $filtros, int $porPagina = 25): array
    {
        $pessoas  = model(PessoaModel::class, false);
        $situacao = $filtros['situacao'] ?? 'ativa';

        if ($situacao !== 'todas') {
            $pessoas->where('situacao', $situacao);
        }

        if (($filtros['tipo'] ?? '') !== '') {
            $pessoas->where('tipo', $filtros['tipo']);
        }

        $this->filtrarPorPesquisa($pessoas, $filtros['pesquisa'] ?? '');

        // Quantas fotos ativas cada pessoa tem, numa subconsulta só (nada de consulta por linha).
        $tabela = $this->banco->prefixTable('pessoas');
        $fotos  = $this->banco->table('fotos_faciais f')
            ->select('COUNT(*)')
            ->where('f.ativa', 1)
            ->where('f.pessoa_id = ' . $tabela . '.id', null, false)
            ->getCompiledSelect();
        $pessoas->select($tabela . '.*, (' . $fotos . ') AS fotos', false);

        /** @var list<array<string, mixed>> $pagina */
        $pagina = $pessoas->orderBy('nome')->paginate($porPagina);

        return ['pessoas' => $pagina, 'paginador' => $pessoas->pager];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function buscarPessoa(int $pessoaId): ?array
    {
        $pessoa = model(PessoaModel::class, false)->find($pessoaId);

        return is_array($pessoa) ? $pessoa : null;
    }

    /**
     * @param array{tipo: string, nome: string, matricula?: string, siape?: string} $dados Já validados.
     *
     * @return array{sucesso: bool, tipo: string, codigo: string, mensagem: string, pessoaId?: int}
     */
    public function criarPessoa(User $operador, array $dados): array
    {
        if (! $operador->can('pessoas.editar')) {
            $mensagem = 'Você não tem permissão para cadastrar pessoas.';

            return $this->resultado(false, 'permissao', 'SEM_PERMISSAO', $mensagem);
        }

        $registro = $this->normalizar($dados) + [
            'situacao'   => 'ativa',
            'created_by' => (int) $operador->id,
            'updated_by' => (int) $operador->id,
        ];

        $pessoaId = 0;
        $concluiu = $this->executar(function () use ($operador, $registro, &$pessoaId): void {
            $pessoaId  = (int) model(PessoaModel::class, false)->insert($registro);
            $descricao = 'Pessoa cadastrada (' . mb_strtolower(PessoaModel::TIPOS[$registro['tipo']]) . ').';
            $this->registrar($operador, 'criar', $pessoaId, $descricao);
        });

        if (! $concluiu) {
            $mensagem = 'Não foi possível cadastrar a pessoa. Tente de novo.';

            return $this->resultado(false, 'inesperado', 'ERRO_INESPERADO', $mensagem);
        }

        return $this->resultado(true, 'sucesso', 'PESSOA_CRIADA', 'Pessoa cadastrada.') + ['pessoaId' => $pessoaId];
    }

    /**
     * @param array{tipo: string, nome: string, situacao: string, matricula?: string, siape?: string} $dados
     *
     * @return array{sucesso: bool, tipo: string, codigo: string, mensagem: string}
     */
    public function alterarPessoa(User $operador, int $pessoaId, array $dados): array
    {
        if (! $operador->can('pessoas.editar')) {
            $mensagem = 'Você não tem permissão para alterar pessoas.';

            return $this->resultado(false, 'permissao', 'SEM_PERMISSAO', $mensagem);
        }

        $atual = $this->buscarPessoa($pessoaId);

        if ($atual === null) {
            return $this->resultado(false, 'regra_negocio', 'PESSOA_INEXISTENTE', 'Pessoa não encontrada.');
        }

        $novo     = $this->normalizar($dados) + ['situacao' => $dados['situacao']];
        $mudancas = array_keys(array_filter(
            self::CAMPOS_EDITAVEIS,
            static fn (string $_rotulo, string $campo): bool => ($atual[$campo] ?? null) !== $novo[$campo],
            ARRAY_FILTER_USE_BOTH,
        ));

        if ($mudancas === []) {
            return $this->resultado(true, 'sucesso', 'SEM_MUDANCAS', 'Nada foi alterado.');
        }

        $rotulos   = array_map(static fn (string $campo): string => self::CAMPOS_EDITAVEIS[$campo], $mudancas);
        $descricao = 'Dados da pessoa alterados: ' . implode(', ', $rotulos) . '.';

        $concluiu = $this->executar(function () use ($operador, $pessoaId, $novo, $descricao): void {
            model(PessoaModel::class, false)->update($pessoaId, $novo + ['updated_by' => (int) $operador->id]);
            $this->registrar($operador, 'alterar', $pessoaId, $descricao);
        });

        if (! $concluiu) {
            return $this->resultado(false, 'inesperado', 'ERRO_INESPERADO', 'Não foi possível salvar. Tente de novo.');
        }

        return $this->resultado(true, 'sucesso', 'PESSOA_ALTERADA', 'Dados salvos.');
    }

    /**
     * Só o campo-chave do tipo fica preenchido; nome sem espaços repetidos.
     *
     * @param array<string, string> $dados
     *
     * @return array{tipo: string, nome: string, matricula: string|null, siape: string|null}
     */
    public function normalizar(array $dados): array
    {
        $tipo  = $dados['tipo'];
        $chave = self::CHAVE_POR_TIPO[$tipo];

        return [
            'tipo'      => $tipo,
            'nome'      => (string) preg_replace('/\s+/u', ' ', trim($dados['nome'])),
            'matricula' => $chave === 'matricula' ? mb_strtoupper(trim($dados['matricula'] ?? '')) : null,
            'siape'     => $chave === 'siape' ? trim($dados['siape'] ?? '') : null,
        ];
    }

    private function filtrarPorPesquisa(PessoaModel $pessoas, string $pesquisa): void
    {
        if ($pesquisa === '') {
            return;
        }

        $escape   = $this->banco->likeEscapeChar;
        $pesquisa = str_replace([$escape, '%', '_'], [$escape . $escape, $escape . '%', $escape . '_'], $pesquisa);

        $pessoas->groupStart()
            ->like('nome', $pesquisa, 'both', null, true)
            ->orLike('matricula', $pesquisa, 'both', null, true)
            ->orLike('siape', $pesquisa, 'both', null, true)
            ->groupEnd();
    }

    private function executar(callable $operacao): bool
    {
        $this->banco->transBegin();

        try {
            $operacao();
            $this->banco->transCommit();
        } catch (Throwable $erro) {
            $this->banco->transRollback();
            log_message('error', 'Falha no cadastro de pessoas: {mensagem}', ['mensagem' => $erro->getMessage()]);

            return false;
        }

        return true;
    }

    private function registrar(User $operador, string $acao, int $pessoaId, string $descricao): void
    {
        $this->auditoria->registrar([
            'modulo'        => self::MODULO,
            'usuario_id'    => (int) $operador->id,
            'acao'          => $acao,
            'entidade_tipo' => 'pessoa',
            'entidade_id'   => $pessoaId,
            'descricao'     => $descricao,
            'resultado'     => 'concluida',
        ]);
    }

    /**
     * @return array{sucesso: bool, tipo: string, codigo: string, mensagem: string}
     */
    private function resultado(bool $sucesso, string $tipo, string $codigo, string $mensagem): array
    {
        return ['sucesso' => $sucesso, 'tipo' => $tipo, 'codigo' => $codigo, 'mensagem' => $mensagem];
    }
}

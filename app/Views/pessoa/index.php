<?= $this->extend('layouts/principal') ?>

<?= $this->section('titulo') ?>Pessoas<?= $this->endSection() ?>

<?= $this->section('conteudo') ?>
<div class="page-header">
    <h1 class="h3 page-title">Pessoas</h1>
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= esc(url_to('painel'), 'attr') ?>">Painel</a></li>
            <li class="breadcrumb-item active" aria-current="page">Pessoas</li>
        </ol>
    </nav>
</div>

<div class="row">
    <div class="col-12 grid-margin stretch-card">
        <div class="card">
            <div class="card-body">
                <h2 class="h4 card-title">Pesquisa</h2>

                <?php if ($erros !== []) : ?>
                    <div class="alert alert-danger" role="alert">
                        Os filtros abaixo foram ignorados por estarem inválidos:
                        <ul class="mb-0 ps-3">
                            <?php foreach ($erros as $erro) : ?>
                                <li><?= esc($erro) ?></li>
                            <?php endforeach ?>
                        </ul>
                    </div>
                <?php endif ?>

                <form action="<?= esc(url_to('pessoas.index'), 'attr') ?>" method="get" class="row g-3 align-items-end">
                    <div class="col-12 col-lg-4">
                        <label for="pesquisa" class="form-label">Nome, matrícula ou SIAPE</label>
                        <input type="search" class="form-control" id="pesquisa" name="pesquisa" maxlength="100"
                               value="<?= esc($filtros['pesquisa'], 'attr') ?>">
                    </div>
                    <div class="col-12 col-md-4 col-lg-2">
                        <label for="tipo" class="form-label">Tipo</label>
                        <select class="form-select" id="tipo" name="tipo">
                            <option value="">Todos</option>
                            <?php foreach ($tipos as $valor => $rotulo) : ?>
                                <option value="<?= esc($valor, 'attr') ?>"<?= $filtros['tipo'] === $valor ? ' selected' : '' ?>><?= esc($rotulo) ?></option>
                            <?php endforeach ?>
                        </select>
                    </div>
                    <div class="col-12 col-md-4 col-lg-2">
                        <label for="situacao" class="form-label">Situação</label>
                        <select class="form-select" id="situacao" name="situacao">
                            <?php foreach ($situacoes as $valor => $rotulo) : ?>
                                <option value="<?= esc($valor, 'attr') ?>"<?= $situacao === $valor ? ' selected' : '' ?>><?= esc($rotulo) ?></option>
                            <?php endforeach ?>
                        </select>
                    </div>
                    <div class="col-12 col-md-4 col-lg-4 d-flex gap-2 acoes">
                        <button type="submit" class="btn btn-primary btn-icon-text">
                            <i class="mdi mdi-magnify btn-icon-prepend" aria-hidden="true"></i> Pesquisar
                        </button>
                        <a href="<?= esc(url_to('pessoas.index'), 'attr') ?>" class="btn btn-secondary">Limpar</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-12 grid-margin stretch-card">
        <div class="card">
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
                    <h2 class="h4 card-title mb-0">Pessoas</h2>
                    <?php if ($podeEditar) : ?>
                        <a href="<?= esc(url_to('pessoas.nova'), 'attr') ?>" class="btn btn-primary btn-icon-text">
                            <i class="mdi mdi-account-plus btn-icon-prepend" aria-hidden="true"></i> Nova pessoa
                        </a>
                    <?php endif ?>
                </div>

                <?php if ($pessoas === []) : ?>
                    <p class="text-muted mb-0">Nenhuma pessoa encontrada.</p>
                <?php else : ?>
                    <div class="table-responsive">
                        <table class="table table-hover tabela-empilhada">
                            <thead>
                                <tr>
                                    <th scope="col">Nome</th>
                                    <th scope="col">Tipo</th>
                                    <th scope="col">Matrícula ou SIAPE</th>
                                    <th scope="col">Situação</th>
                                    <th scope="col" class="text-end">Fotos</th>
                                    <?php if ($podeEditar || $podeCadastrarRosto) : ?>
                                        <th scope="col"><span class="visually-hidden">Ações</span></th>
                                    <?php endif ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($pessoas as $pessoa) : ?>
                                    <tr>
                                        <td><?= esc($pessoa['nome']) ?></td>
                                        <td data-rotulo="Tipo"><?= esc($tipos[$pessoa['tipo']] ?? $pessoa['tipo']) ?></td>
                                        <td class="text-nowrap" data-rotulo="Matrícula ou SIAPE"><?= esc($pessoa['matricula'] ?? $pessoa['siape'] ?? '') ?></td>
                                        <td data-rotulo="Situação">
                                            <?php if ($pessoa['situacao'] === 'ativa') : ?>
                                                <span class="badge badge-success">Ativa</span>
                                            <?php else : ?>
                                                <span class="badge badge-secondary">Inativa</span>
                                            <?php endif ?>
                                        </td>
                                        <td class="text-end" data-rotulo="Fotos">
                                            <?php if ($podeVerFotos && (int) $pessoa['fotos'] > 0) : ?>
                                                <a href="<?= esc(url_to('fotos.index', $pessoa['id']), 'attr') ?>">
                                                    <?= esc((string) $pessoa['fotos']) ?><span class="visually-hidden"> fotos de <?= esc($pessoa['nome']) ?></span>
                                                </a>
                                            <?php else : ?>
                                                <?= esc((string) $pessoa['fotos']) ?>
                                            <?php endif ?>
                                        </td>
                                        <?php if ($podeEditar || $podeCadastrarRosto) : ?>
                                            <td class="text-end text-nowrap tabela-acoes">
                                                <?php if ($podeCadastrarRosto && $pessoa['situacao'] === 'ativa') : ?>
                                                    <a href="<?= esc(url_to('rostos.cadastrar', $pessoa['id']), 'attr') ?>" class="btn btn-sm btn-outline-primary">
                                                        Rosto<span class="visually-hidden"> de <?= esc($pessoa['nome']) ?></span>
                                                    </a>
                                                <?php endif ?>
                                                <?php if ($podeEditar) : ?>
                                                    <a href="<?= esc(url_to('pessoas.editar', $pessoa['id']), 'attr') ?>" class="btn btn-sm btn-outline-light">
                                                        Editar<span class="visually-hidden"> <?= esc($pessoa['nome']) ?></span>
                                                    </a>
                                                <?php endif ?>
                                            </td>
                                        <?php endif ?>
                                    </tr>
                                <?php endforeach ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="mt-3">
                        <?= $this->include('partials/paginacao') ?>
                    </div>
                <?php endif ?>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->extend('layouts/principal') ?>

<?= $this->section('titulo') ?>Contas<?= $this->endSection() ?>

<?= $this->section('conteudo') ?>
<div class="page-header">
    <h1 class="h3 page-title">Contas</h1>
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= esc(url_to('painel'), 'attr') ?>">Painel</a></li>
            <li class="breadcrumb-item active" aria-current="page">Contas</li>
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

                <form action="<?= esc(url_to('contas.index'), 'attr') ?>" method="get" class="row g-3 align-items-end">
                    <div class="col-12 col-lg-5">
                        <label for="pesquisa" class="form-label">Nome de usuário ou e-mail</label>
                        <input type="search" class="form-control" id="pesquisa" name="pesquisa" maxlength="100"
                               value="<?= esc($filtros['pesquisa'], 'attr') ?>">
                    </div>
                    <div class="col-12 col-md-6 col-lg-3">
                        <label for="situacao" class="form-label">Situação</label>
                        <select class="form-select" id="situacao" name="situacao">
                            <?php foreach ($situacoes as $valor => $rotulo) : ?>
                                <option value="<?= esc($valor, 'attr') ?>"<?= $situacao === $valor ? ' selected' : '' ?>><?= esc($rotulo) ?></option>
                            <?php endforeach ?>
                        </select>
                    </div>
                    <div class="col-12 col-md-6 col-lg-4 d-flex gap-2 acoes">
                        <button type="submit" class="btn btn-primary btn-icon-text">
                            <i class="mdi mdi-magnify btn-icon-prepend" aria-hidden="true"></i> Pesquisar
                        </button>
                        <a href="<?= esc(url_to('contas.index'), 'attr') ?>" class="btn btn-secondary">Limpar</a>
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
                    <h2 class="h4 card-title mb-0">Contas</h2>
                    <?php if ($podeCriar) : ?>
                        <a href="<?= esc(url_to('contas.nova'), 'attr') ?>" class="btn btn-primary btn-icon-text">
                            <i class="mdi mdi-account-plus btn-icon-prepend" aria-hidden="true"></i> Nova conta
                        </a>
                    <?php endif ?>
                </div>

                <?php if ($contas === []) : ?>
                    <p class="text-muted mb-0">Nenhuma conta encontrada.</p>
                <?php else : ?>
                    <div class="table-responsive">
                        <table class="table table-hover tabela-empilhada">
                            <thead>
                                <tr>
                                    <th scope="col">Nome de usuário</th>
                                    <th scope="col">E-mail</th>
                                    <th scope="col">Grupos</th>
                                    <th scope="col">Situação</th>
                                    <th scope="col">Último acesso</th>
                                    <?php if ($podeAdministrar) : ?>
                                        <th scope="col"><span class="visually-hidden">Ações</span></th>
                                    <?php endif ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($contas as $conta) : ?>
                                    <tr>
                                        <td><?= esc($conta['username']) ?></td>
                                        <td data-rotulo="E-mail"><?= esc($conta['email']) ?></td>
                                        <td data-rotulo="Grupos"><?= esc(implode(', ', $conta['grupos'])) ?></td>
                                        <td data-rotulo="Situação">
                                            <?php if ($conta['ativa']) : ?>
                                                <span class="badge badge-success">Ativa</span>
                                            <?php else : ?>
                                                <span class="badge badge-secondary">Inativa</span>
                                            <?php endif ?>
                                        </td>
                                        <td class="text-nowrap" data-rotulo="Último acesso"><?= esc($conta['ultimoAcesso'] !== '' ? $conta['ultimoAcesso'] : 'Nunca') ?></td>
                                        <?php if ($podeAdministrar) : ?>
                                            <td class="text-end tabela-acoes">
                                                <a href="<?= esc(url_to('acessos.editar', $conta['id']), 'attr') ?>" class="btn btn-sm btn-outline-light">
                                                    Gerenciar<span class="visually-hidden"> <?= esc($conta['username']) ?></span>
                                                </a>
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

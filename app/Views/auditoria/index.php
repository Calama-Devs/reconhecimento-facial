<?= $this->extend('layouts/principal') ?>

<?= $this->section('titulo') ?>Auditoria<?= $this->endSection() ?>

<?= $this->section('conteudo') ?>
<?php
$classesResultado = ['concluida' => 'badge-success', 'recusada' => 'badge-warning', 'erro' => 'badge-danger'];
$selecionado      = static fn (string $campo, string $valor): string => $filtros[$campo] === $valor ? ' selected' : '';
?>
<div class="page-header">
    <h1 class="h3 page-title">Auditoria</h1>
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= esc(url_to('painel'), 'attr') ?>">Painel</a></li>
            <li class="breadcrumb-item active" aria-current="page">Auditoria</li>
        </ol>
    </nav>
</div>

<div class="row">
    <div class="col-12 grid-margin stretch-card">
        <div class="card">
            <div class="card-body">
                <h2 class="h4 card-title">Filtros</h2>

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

                <form action="<?= esc(url_to('auditoria.index'), 'attr') ?>" method="get" class="row g-3 align-items-end">
                    <div class="col-12 col-md-6 col-xl-2">
                        <label for="data_inicio" class="form-label">De</label>
                        <input type="date" class="form-control" id="data_inicio" name="data_inicio" value="<?= esc($filtros['data_inicio'], 'attr') ?>">
                    </div>
                    <div class="col-12 col-md-6 col-xl-2">
                        <label for="data_fim" class="form-label">Até</label>
                        <input type="date" class="form-control" id="data_fim" name="data_fim" value="<?= esc($filtros['data_fim'], 'attr') ?>">
                    </div>
                    <div class="col-12 col-md-6 col-xl-2">
                        <label for="modulo" class="form-label">Módulo</label>
                        <select class="form-select" id="modulo" name="modulo">
                            <option value="">Todos</option>
                            <?php foreach ($opcoes['modulos'] as $modulo) : ?>
                                <option value="<?= esc($modulo, 'attr') ?>"<?= $selecionado('modulo', $modulo) ?>><?= esc($modulo) ?></option>
                            <?php endforeach ?>
                        </select>
                    </div>
                    <div class="col-12 col-md-6 col-xl-2">
                        <label for="acao" class="form-label">Ação</label>
                        <select class="form-select" id="acao" name="acao">
                            <option value="">Todas</option>
                            <?php foreach ($opcoes['acoes'] as $acao) : ?>
                                <option value="<?= esc($acao, 'attr') ?>"<?= $selecionado('acao', $acao) ?>><?= esc($acao) ?></option>
                            <?php endforeach ?>
                        </select>
                    </div>
                    <div class="col-12 col-md-6 col-xl-2">
                        <label for="resultado" class="form-label">Resultado</label>
                        <select class="form-select" id="resultado" name="resultado">
                            <option value="">Todos</option>
                            <?php foreach ($resultados as $valor => $rotulo) : ?>
                                <option value="<?= esc($valor, 'attr') ?>"<?= $selecionado('resultado', $valor) ?>><?= esc($rotulo) ?></option>
                            <?php endforeach ?>
                        </select>
                    </div>
                    <div class="col-12 col-md-6 col-xl-2">
                        <label for="usuario_id" class="form-label">Conta</label>
                        <select class="form-select" id="usuario_id" name="usuario_id">
                            <option value="">Todas</option>
                            <?php foreach ($opcoes['contas'] as $conta) : ?>
                                <option value="<?= esc($conta['id'], 'attr') ?>"<?= $selecionado('usuario_id', (string) $conta['id']) ?>><?= esc($conta['username']) ?></option>
                            <?php endforeach ?>
                        </select>
                    </div>
                    <div class="col-12 d-flex gap-2 acoes">
                        <button type="submit" class="btn btn-primary btn-icon-text">
                            <i class="mdi mdi-filter-outline btn-icon-prepend" aria-hidden="true"></i> Filtrar
                        </button>
                        <a href="<?= esc(url_to('auditoria.index'), 'attr') ?>" class="btn btn-secondary">Limpar</a>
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
                <h2 class="h4 card-title">Eventos</h2>

                <?php if ($eventos === []) : ?>
                    <p class="text-muted mb-0">Nenhum evento encontrado.</p>
                <?php else : ?>
                    <div class="table-responsive">
                        <table class="table table-hover tabela-empilhada">
                            <thead>
                                <tr>
                                    <th scope="col">Data e hora</th>
                                    <th scope="col">Módulo</th>
                                    <th scope="col">Ação</th>
                                    <th scope="col">Resultado</th>
                                    <th scope="col">Conta</th>
                                    <th scope="col">Entidade</th>
                                    <th scope="col">Descrição</th>
                                    <th scope="col">IP</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($eventos as $evento) : ?>
                                    <tr>
                                        <td class="text-nowrap"><?= esc(data_hora_br($evento['created_at'])) ?></td>
                                        <td data-rotulo="Módulo"><?= esc($evento['modulo']) ?></td>
                                        <td data-rotulo="Ação"><?= esc($evento['acao']) ?></td>
                                        <td data-rotulo="Resultado">
                                            <span class="badge <?= $classesResultado[$evento['resultado']] ?? 'badge-info' ?>">
                                                <?= esc($resultados[$evento['resultado']] ?? $evento['resultado']) ?>
                                            </span>
                                        </td>
                                        <td data-rotulo="Conta"><?= esc($evento['conta'] ?? 'Sistema') ?></td>
                                        <td class="text-nowrap" data-rotulo="Entidade">
                                            <?= esc($evento['entidade_tipo']) ?><?= $evento['entidade_id'] !== null ? ' #' . esc($evento['entidade_id']) : '' ?>
                                        </td>
                                        <td class="text-wrap" data-rotulo="Descrição"><?= esc($evento['descricao']) ?></td>
                                        <td class="text-nowrap" data-rotulo="IP"><?= esc($evento['ip'] ?? '') ?></td>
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

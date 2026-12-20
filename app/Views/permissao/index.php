<?= $this->extend('layouts/principal') ?>

<?= $this->section('titulo') ?>Permissões<?= $this->endSection() ?>

<?= $this->section('conteudo') ?>
<div class="page-header">
    <h1 class="h3 page-title">Permissões</h1>
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= esc(url_to('painel'), 'attr') ?>">Painel</a></li>
            <li class="breadcrumb-item active" aria-current="page">Permissões</li>
        </ol>
    </nav>
</div>

<div class="row">
    <div class="col-12 grid-margin stretch-card">
        <div class="card">
            <div class="card-body">
                <h2 class="h4 card-title">O que cada grupo pode fazer</h2>
                <p class="text-muted">
                    Os grupos e as permissões são definidos no código do sistema e só mudam numa nova versão.
                    Para dar acesso a alguém, altere os grupos da conta em Contas.
                </p>

                <div class="table-responsive">
                    <table class="table table-hover tabela-matriz">
                        <thead>
                            <tr>
                                <th scope="col">Permissão</th>
                                <?php foreach ($grupos as $grupo) : ?>
                                    <th scope="col" class="text-center"><?= esc($grupo['title']) ?></th>
                                <?php endforeach ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($permissoes as $permissao => $descricao) : ?>
                                <tr>
                                    <th scope="row" class="fw-normal">
                                        <?= esc($descricao) ?>
                                        <div class="text-muted small font-monospace"><?= esc($permissao) ?></div>
                                    </th>
                                    <?php foreach (array_keys($grupos) as $nome) : ?>
                                        <td class="text-center">
                                            <?php if (in_array($permissao, $matriz[$nome] ?? [], true)) : ?>
                                                <i class="mdi mdi-check-bold text-success" aria-hidden="true"></i>
                                                <span class="visually-hidden">Sim</span>
                                            <?php else : ?>
                                                <span class="text-muted" aria-hidden="true">·</span>
                                                <span class="visually-hidden">Não</span>
                                            <?php endif ?>
                                        </td>
                                    <?php endforeach ?>
                                </tr>
                            <?php endforeach ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

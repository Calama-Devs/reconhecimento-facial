<?= $this->extend('layouts/principal') ?>

<?= $this->section('titulo') ?>Acessos da conta<?= $this->endSection() ?>

<?= $this->section('conteudo') ?>
<div class="page-header">
    <h1 class="h3 page-title">Acessos da conta <?= esc($conta['username']) ?></h1>
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= esc(url_to('painel'), 'attr') ?>">Painel</a></li>
            <li class="breadcrumb-item"><a href="<?= esc(url_to('contas.index'), 'attr') ?>">Contas</a></li>
            <li class="breadcrumb-item active" aria-current="page"><?= esc($conta['username']) ?></li>
        </ol>
    </nav>
</div>

<?php if ($ehPropriaConta) : ?>
    <div class="alert alert-info" role="alert">
        Esta é a sua conta. Por segurança, seus próprios acessos só podem ser alterados por outro superadministrador.
        Para trocar sua senha, use Minha senha.
    </div>
<?php endif ?>

<div class="row">
    <div class="col-12 col-xl-4 grid-margin stretch-card">
        <div class="card">
            <div class="card-body">
                <h2 class="h4 card-title">Conta</h2>
                <dl class="mb-0">
                    <dt>Nome de usuário</dt>
                    <dd><?= esc($conta['username']) ?></dd>
                    <dt>E-mail</dt>
                    <dd class="text-break"><?= esc($conta['email']) ?></dd>
                    <dt>Situação</dt>
                    <dd>
                        <?php if ($conta['ativa']) : ?>
                            <span class="badge badge-success">Ativa</span>
                        <?php else : ?>
                            <span class="badge badge-secondary">Inativa</span>
                        <?php endif ?>
                    </dd>
                    <dt>Último acesso</dt>
                    <dd class="mb-0"><?= esc($conta['ultimoAcesso'] !== '' ? $conta['ultimoAcesso'] : 'Nunca') ?></dd>
                </dl>
            </div>
        </div>
    </div>

    <div class="col-12 col-xl-8 grid-margin stretch-card">
        <div class="card">
            <div class="card-body">
                <h2 class="h4 card-title">Grupos</h2>

                <form action="<?= esc(url_to('acessos.grupos', $conta['id']), 'attr') ?>" method="post">
                    <?= csrf_field() ?>
                    <fieldset<?= $ehPropriaConta ? ' disabled' : '' ?>>
                        <legend class="visually-hidden">Grupos da conta</legend>
                        <?php foreach ($grupos as $nome => $grupo) : ?>
                            <div class="form-check mb-3">
                                <input class="form-check-input ms-0" type="checkbox" name="grupos[]" id="grupo-<?= esc($nome, 'attr') ?>"
                                       value="<?= esc($nome, 'attr') ?>"<?= in_array($nome, $gruposDaConta, true) ? ' checked' : '' ?>
                                       aria-describedby="descricao-grupo-<?= esc($nome, 'attr') ?>">
                                <label class="form-check-label ms-2" for="grupo-<?= esc($nome, 'attr') ?>"><?= esc($grupo['title']) ?></label>
                                <div id="descricao-grupo-<?= esc($nome, 'attr') ?>" class="form-text ms-4"><?= esc($grupo['description']) ?></div>
                            </div>
                        <?php endforeach ?>

                        <button type="submit" class="btn btn-primary btn-icon-text">
                            <i class="mdi mdi-content-save btn-icon-prepend" aria-hidden="true"></i> Salvar grupos
                        </button>
                        <a href="<?= esc(url_to('permissoes.index'), 'attr') ?>" class="btn btn-link">Ver o que cada grupo pode fazer</a>
                    </fieldset>
                </form>
            </div>
        </div>
    </div>
</div>

<?php if (! $ehPropriaConta) : ?>
    <div class="row">
        <div class="col-12 grid-margin stretch-card">
            <div class="card">
                <div class="card-body">
                    <h2 class="h4 card-title">Senha e situação</h2>
                    <div class="d-flex flex-wrap gap-3">
                        <form action="<?= esc(url_to('acessos.senha', $conta['id']), 'attr') ?>" method="post"
                              data-confirmar="A senha atual desta conta deixa de valer agora. Gerar a nova senha temporária?">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn btn-warning btn-icon-text">
                                <i class="mdi mdi-lock-reset btn-icon-prepend" aria-hidden="true"></i> Gerar nova senha temporária
                            </button>
                        </form>

                        <?php if ($conta['ativa']) : ?>
                            <form action="<?= esc(url_to('acessos.desativar', $conta['id']), 'attr') ?>" method="post"
                                  data-confirmar="A conta não vai mais conseguir entrar. Desativar?">
                                <?= csrf_field() ?>
                                <button type="submit" class="btn btn-danger btn-icon-text">
                                    <i class="mdi mdi-account-off btn-icon-prepend" aria-hidden="true"></i> Desativar conta
                                </button>
                            </form>
                        <?php else : ?>
                            <form action="<?= esc(url_to('acessos.reativar', $conta['id']), 'attr') ?>" method="post">
                                <?= csrf_field() ?>
                                <button type="submit" class="btn btn-success btn-icon-text">
                                    <i class="mdi mdi-account-check btn-icon-prepend" aria-hidden="true"></i> Reativar conta
                                </button>
                            </form>
                        <?php endif ?>
                    </div>
                    <p class="form-text mt-3 mb-0">
                        A nova senha substitui a atual na hora, e a pessoa precisa trocá-la no próximo acesso.
                        A conta desativada não entra mais e, se estiver aberta, sai na próxima página.
                    </p>
                </div>
            </div>
        </div>
    </div>
<?php endif ?>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= esc(asset_versionado('js/acesso/editar.js'), 'attr') ?>"></script>
<?= $this->endSection() ?>

<?= $this->extend('layouts/principal') ?>

<?= $this->section('titulo') ?><?= esc($titulo) ?><?= $this->endSection() ?>

<?= $this->section('conteudo') ?>
<div class="page-header">
    <h1 class="h3 page-title"><?= esc($titulo) ?></h1>
</div>

<div class="row">
    <div class="col-12 col-lg-8 col-xl-6 grid-margin stretch-card">
        <div class="card">
            <div class="card-body">
                <p><?= esc($frase) ?> <strong><?= esc($username) ?></strong>. Esta é a senha temporária:</p>

                <div class="input-group mb-3">
                    <input type="text" class="form-control font-monospace fs-5" id="senha-temporaria"
                           value="<?= esc($senhaTemporaria, 'attr') ?>" readonly aria-label="Senha temporária">
                    <button type="button" class="btn btn-outline-light" id="copiar-senha" data-alvo="senha-temporaria">
                        <i class="mdi mdi-content-copy" aria-hidden="true"></i> Copiar
                    </button>
                </div>

                <div class="alert alert-warning" role="alert">
                    Entregue a senha diretamente à pessoa. Ela não aparece de novo: se perder, gere uma nova.
                    No primeiro acesso, a pessoa vai criar a própria senha.
                </div>

                <a href="<?= esc(url_to('contas.index'), 'attr') ?>" class="btn btn-primary">Voltar para as contas</a>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= esc(asset_versionado('js/conta/copiar-senha.js'), 'attr') ?>"></script>
<?= $this->endSection() ?>

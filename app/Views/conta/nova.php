<?= $this->extend('layouts/principal') ?>

<?= $this->section('titulo') ?>Nova conta<?= $this->endSection() ?>

<?= $this->section('conteudo') ?>
<div class="page-header">
    <h1 class="h3 page-title">Nova conta</h1>
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= esc(url_to('painel'), 'attr') ?>">Painel</a></li>
            <li class="breadcrumb-item"><a href="<?= esc(url_to('contas.index'), 'attr') ?>">Contas</a></li>
            <li class="breadcrumb-item active" aria-current="page">Nova conta</li>
        </ol>
    </nav>
</div>

<div class="row">
    <div class="col-12 col-lg-8 col-xl-6 grid-margin stretch-card">
        <div class="card">
            <div class="card-body">
                <p class="text-muted">
                    A conta nasce só com acesso ao laboratório facial e com uma senha temporária, que aparece na próxima tela.
                    No primeiro acesso, a pessoa cria a própria senha.
                </p>

                <form action="<?= esc(url_to('contas.criar'), 'attr') ?>" method="post">
                    <?= csrf_field() ?>

                    <div class="mb-3">
                        <label for="username" class="form-label">Nome de usuário</label>
                        <input type="text" class="form-control" id="username" name="username" value="<?= esc(old('username') ?? '', 'attr') ?>"
                               minlength="3" maxlength="30" pattern="[A-Za-z0-9.]+" autocomplete="off" required
                               aria-describedby="ajuda-username">
                        <div id="ajuda-username" class="form-text">De 3 a 30 caracteres: letras sem acento, números e ponto. Ex.: maria.silva</div>
                    </div>

                    <div class="mb-4">
                        <label for="email" class="form-label">E-mail</label>
                        <input type="email" class="form-control" id="email" name="email" value="<?= esc(old('email') ?? '', 'attr') ?>"
                               maxlength="254" autocomplete="off" required>
                    </div>

                    <div class="d-flex gap-2 acoes">
                        <button type="submit" class="btn btn-primary btn-icon-text">
                            <i class="mdi mdi-account-plus btn-icon-prepend" aria-hidden="true"></i> Criar conta
                        </button>
                        <a href="<?= esc(url_to('contas.index'), 'attr') ?>" class="btn btn-secondary">Cancelar</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

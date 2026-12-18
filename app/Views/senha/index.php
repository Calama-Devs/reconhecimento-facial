<?= $this->extend('layouts/principal') ?>

<?= $this->section('titulo') ?>Minha senha<?= $this->endSection() ?>

<?= $this->section('conteudo') ?>
<div class="page-header">
    <h1 class="h3 page-title">Minha senha</h1>
</div>

<div class="row">
    <div class="col-12 col-lg-8 col-xl-6 grid-margin stretch-card">
        <div class="card">
            <div class="card-body">
                <?php if ($trocaObrigatoria) : ?>
                    <div class="alert alert-warning" role="alert">
                        Sua senha foi definida por outra pessoa. Crie uma senha só sua para continuar.
                    </div>
                <?php endif ?>

                <form action="<?= esc(url_to('senha.atualizar'), 'attr') ?>" method="post">
                    <?= csrf_field() ?>

                    <div class="mb-3">
                        <label for="senha_atual" class="form-label">Senha atual</label>
                        <input type="password" class="form-control" id="senha_atual" name="senha_atual"
                               autocomplete="current-password" required>
                    </div>

                    <div class="mb-3">
                        <label for="nova_senha" class="form-label">Nova senha</label>
                        <input type="password" class="form-control" id="nova_senha" name="nova_senha"
                               autocomplete="new-password" minlength="12" required aria-describedby="ajuda-nova-senha">
                        <div id="ajuda-nova-senha" class="form-text">
                            Pelo menos 12 caracteres. Evite palavras comuns e partes do seu nome ou e-mail.
                        </div>
                    </div>

                    <div class="mb-4">
                        <label for="confirmacao_senha" class="form-label">Repita a nova senha</label>
                        <input type="password" class="form-control" id="confirmacao_senha" name="confirmacao_senha"
                               autocomplete="new-password" minlength="12" required>
                    </div>

                    <button type="submit" class="btn btn-primary btn-icon-text">
                        <i class="mdi mdi-lock-reset btn-icon-prepend" aria-hidden="true"></i> Trocar senha
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

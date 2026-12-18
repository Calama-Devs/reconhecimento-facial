<?= $this->extend('layouts/autenticacao') ?>

<?= $this->section('titulo') ?>Nova senha<?= $this->endSection() ?>

<?= $this->section('conteudo') ?>
<main class="content-wrapper full-page-wrapper auth login-2 login-bg p-0 d-flex flex-wrap align-items-stretch">
    <div class="card login-cartao col-12 col-md-5 col-lg-4 d-flex flex-column justify-content-between p-4 p-xl-5 border-0 shadow-lg">
        <div class="my-auto w-100">
            <?= view('partials/autenticacao_topo', ['titulo' => 'Nova senha', 'orientacao' => 'Crie a nova senha da sua conta.']) ?>

            <form action="<?= esc(url_to('senha.salvar', $token), 'attr') ?>" method="post">
                <?= csrf_field() ?>

                <div class="form-group mb-3">
                    <label for="nova_senha" class="form-label text-light fw-medium">Nova senha</label>
                    <input type="password" class="form-control p_input text-light" id="nova_senha" name="nova_senha"
                           autocomplete="new-password" minlength="12" required autofocus aria-describedby="ajuda-nova-senha">
                    <div id="ajuda-nova-senha" class="form-text">
                        Pelo menos 12 caracteres. Evite palavras comuns e partes do seu nome ou e-mail.
                    </div>
                </div>

                <div class="form-group mb-4">
                    <label for="confirmacao_senha" class="form-label text-light fw-medium">Repita a nova senha</label>
                    <input type="password" class="form-control p_input text-light" id="confirmacao_senha" name="confirmacao_senha"
                           autocomplete="new-password" minlength="12" required>
                </div>

                <div class="d-grid mb-3">
                    <button type="submit" class="btn btn-primary py-2 fw-semibold">
                        <i class="mdi mdi-lock-reset me-1" aria-hidden="true"></i> Salvar nova senha
                    </button>
                </div>
            </form>
        </div>

        <?= $this->include('partials/autenticacao_rodape') ?>
    </div>

    <?= $this->include('partials/autenticacao_apresentacao') ?>
</main>
<?= $this->endSection() ?>

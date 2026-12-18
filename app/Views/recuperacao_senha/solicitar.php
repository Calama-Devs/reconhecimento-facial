<?= $this->extend('layouts/autenticacao') ?>

<?= $this->section('titulo') ?>Recuperar senha<?= $this->endSection() ?>

<?= $this->section('conteudo') ?>
<main class="content-wrapper full-page-wrapper auth login-2 login-bg p-0 d-flex flex-wrap align-items-stretch">
    <div class="card login-cartao col-12 col-md-5 col-lg-4 d-flex flex-column justify-content-between p-4 p-xl-5 border-0 shadow-lg">
        <div class="my-auto w-100">
            <?= view('partials/autenticacao_topo', ['titulo' => 'Recuperar senha', 'orientacao' => 'Informe o e-mail da sua conta. Vamos enviar um link para você criar uma nova senha.']) ?>

            <form action="<?= esc(url_to('senha.solicitar'), 'attr') ?>" method="post">
                <?= csrf_field() ?>

                <div class="form-group mb-4">
                    <label for="email" class="form-label text-light fw-medium">E-mail</label>
                    <input type="email" class="form-control p_input text-light" id="email" name="email"
                           inputmode="email" autocomplete="username" maxlength="254"
                           value="<?= esc(old('email') ?? '', 'attr') ?>" required autofocus>
                </div>

                <div class="d-grid mb-3">
                    <button type="submit" class="btn btn-primary py-2 fw-semibold">
                        <i class="mdi mdi-email-send-outline me-1" aria-hidden="true"></i> Enviar link
                    </button>
                </div>
            </form>

            <p class="text-center small mb-0">
                <a href="<?= esc(url_to('login'), 'attr') ?>">Voltar para o login</a>
            </p>
        </div>

        <?= $this->include('partials/autenticacao_rodape') ?>
    </div>

    <?= $this->include('partials/autenticacao_apresentacao') ?>
</main>
<?= $this->endSection() ?>

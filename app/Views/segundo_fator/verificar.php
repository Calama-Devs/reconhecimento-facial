<?= $this->extend('layouts/autenticacao') ?>

<?= $this->section('titulo') ?>Código de acesso<?= $this->endSection() ?>

<?= $this->section('conteudo') ?>
<main class="content-wrapper full-page-wrapper auth login-2 login-bg p-0 d-flex flex-wrap align-items-stretch">
    <div class="card login-cartao col-12 col-md-5 col-lg-4 d-flex flex-column justify-content-between p-4 p-xl-5 border-0 shadow-lg">
        <div class="my-auto w-100">
            <?= view('partials/autenticacao_topo', [
                'titulo'     => 'Código de acesso',
                'orientacao' => 'Enviamos um código de 6 dígitos para o e-mail da sua conta.',
            ]) ?>

            <form action="<?= esc(url_to('auth-action-verify'), 'attr') ?>" method="post">
                <?= csrf_field() ?>

                <div class="form-group mb-4">
                    <label for="codigo" class="form-label text-light fw-medium">Código</label>
                    <input type="text" class="form-control p_input text-light" id="codigo" name="codigo"
                           inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6"
                           required autofocus aria-describedby="ajuda-codigo">
                    <div id="ajuda-codigo" class="form-text">O código vale por <?= esc((string) $validadeEmMinutos) ?> minutos.</div>
                </div>

                <div class="d-grid mb-3">
                    <button type="submit" class="btn btn-primary py-2 fw-semibold">
                        <i class="mdi mdi-shield-check me-1" aria-hidden="true"></i> Confirmar
                    </button>
                </div>
            </form>

            <div class="d-flex justify-content-between small">
                <form action="<?= esc(url_to('auth-action-handle'), 'attr') ?>" method="post">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-link p-0 small">Enviar outro código</button>
                </form>
                <form action="<?= esc(url_to('logout'), 'attr') ?>" method="post">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-link p-0 small">Entrar com outra conta</button>
                </form>
            </div>
        </div>

        <?= $this->include('partials/autenticacao_rodape') ?>
    </div>

    <?= $this->include('partials/autenticacao_apresentacao') ?>
</main>
<?= $this->endSection() ?>

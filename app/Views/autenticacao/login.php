<?= $this->extend('layouts/autenticacao') ?>

<?= $this->section('titulo') ?>Entrar<?= $this->endSection() ?>

<?= $this->section('conteudo') ?>
<main class="content-wrapper full-page-wrapper auth login-2 login-bg p-0 d-flex flex-wrap align-items-stretch">
    <div class="card login-cartao col-12 col-md-5 col-lg-4 d-flex flex-column justify-content-between p-4 p-xl-5 border-0 shadow-lg">
        <div class="my-auto w-100">
            <?= view('partials/autenticacao_topo', ['titulo' => 'Entrar', 'orientacao' => 'Informe seu e-mail e sua senha.']) ?>

            <form action="<?= esc(url_to('login'), 'attr') ?>" method="post">
                <?= csrf_field() ?>

                <div class="form-group mb-3">
                    <label for="email" class="form-label text-light fw-medium">E-mail <span class="text-danger">*</span></label>
                    <input type="email" class="form-control p_input text-light" id="email" name="email"
                           inputmode="email" autocomplete="username" placeholder="seu.email@ifro.edu.br"
                           value="<?= esc(old('email'), 'attr') ?>" required autofocus>
                </div>

                <div class="form-group mb-4">
                    <label for="password" class="form-label text-light fw-medium">Senha <span class="text-danger">*</span></label>
                    <div class="position-relative">
                        <input type="password" class="form-control p_input text-light login-campo-senha" id="password" name="password"
                               autocomplete="current-password" placeholder="Digite sua senha" required>
                        <button type="button" id="alternar-senha" class="btn position-absolute top-50 end-0 translate-middle-y border-0"
                                aria-label="Mostrar senha" aria-controls="password">
                            <i class="mdi mdi-eye" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>

                <div class="text-center d-grid gap-2 mb-3">
                    <button type="submit" class="btn btn-primary btn-block enter-btn py-2 fw-semibold">
                        <i class="mdi mdi-login me-1" aria-hidden="true"></i> Entrar
                    </button>
                </div>

                <p class="text-center small mb-0">
                    <a href="<?= esc(url_to('senha.recuperar'), 'attr') ?>">Esqueci minha senha</a>
                </p>
            </form>
        </div>

        <?= $this->include('partials/autenticacao_rodape') ?>
    </div>

    <?= $this->include('partials/autenticacao_apresentacao') ?>
</main>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= esc(asset_versionado('vendor/js/vendor.bundle.base.js'), 'attr') ?>"></script>
<script src="<?= esc(asset_versionado('js/autenticacao/login.js'), 'attr') ?>"></script>
<?= $this->endSection() ?>

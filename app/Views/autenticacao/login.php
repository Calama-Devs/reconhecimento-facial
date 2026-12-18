<?= $this->extend('layouts/autenticacao') ?>

<?= $this->section('titulo') ?>Entrar<?= $this->endSection() ?>

<?= $this->section('conteudo') ?>
<main class="content-wrapper full-page-wrapper auth login-2 login-bg p-0 d-flex flex-wrap align-items-stretch">
    <div class="card login-cartao col-12 col-md-5 col-lg-4 d-flex flex-column justify-content-between p-4 p-xl-5 border-0 shadow-lg">
        <div class="my-auto w-100">
            <div class="mb-4 text-center">
                <div class="d-flex align-items-center justify-content-center mb-3">
                    <img src="<?= esc(asset_versionado('images/logo-ifro-mini.jpg'), 'attr') ?>" alt="Logo do IFRO" class="login-logo me-2">
                    <div class="text-start">
                        <h1 class="h4 text-white mb-0 fw-bold">Sistema de Acesso</h1>
                        <small class="text-muted">IFRO Campus Porto Velho Calama</small>
                    </div>
                </div>
                <h2 class="h3 card-title mb-1 text-light">Entrar</h2>
                <p class="text-muted small mb-3">Informe seu e-mail e sua senha.</p>

                <?php if (session('error') !== null) : ?>
                    <div class="alert alert-danger py-2 small mb-0" role="alert"><?= esc(session('error')) ?></div>
                <?php elseif (session('errors') !== null) : ?>
                    <div class="alert alert-danger py-2 small mb-0" role="alert">
                        <?php foreach ((array) session('errors') as $erro) : ?>
                            <?= esc($erro) ?><br>
                        <?php endforeach ?>
                    </div>
                <?php endif ?>

                <?php if (session('message') !== null) : ?>
                    <div class="alert alert-success py-2 small mt-3 mb-0" role="alert"><?= esc(session('message')) ?></div>
                <?php endif ?>
            </div>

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
            </form>
        </div>

        <div class="mt-4 pt-3 border-top border-secondary text-center">
            <p class="text-muted small mb-0">&copy; <?= esc(date('Y')) ?> IFRO Campus Porto Velho Calama &middot; Calama Devs</p>
        </div>
    </div>

    <div class="col-12 col-md-7 col-lg-8 d-none d-md-flex flex-column justify-content-center align-items-center p-4 p-xl-5">
        <div class="login-apresentacao p-4 p-xl-5 text-white shadow-lg">
            <h2 class="display-6 fw-bold text-white mb-2">Sistema de Acesso</h2>
            <p class="text-muted mb-4">Identidade e controle de acesso do campus.</p>
            <div class="login-apresentacao-nota p-3 rounded">
                <p class="text-light mb-0 small">
                    Sistema desenvolvido pelo time Calama Devs para o IFRO Campus Porto Velho Calama.
                </p>
            </div>
        </div>
    </div>
</main>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= esc(asset_versionado('vendor/js/vendor.bundle.base.js'), 'attr') ?>"></script>
<script src="<?= esc(asset_versionado('js/autenticacao/login.js'), 'attr') ?>"></script>
<?= $this->endSection() ?>

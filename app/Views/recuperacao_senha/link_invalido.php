<?= $this->extend('layouts/autenticacao') ?>

<?= $this->section('titulo') ?>Link inválido<?= $this->endSection() ?>

<?= $this->section('conteudo') ?>
<main class="content-wrapper full-page-wrapper auth login-2 login-bg p-0 d-flex flex-wrap align-items-stretch">
    <div class="card login-cartao col-12 col-md-5 col-lg-4 d-flex flex-column justify-content-between p-4 p-xl-5 border-0 shadow-lg">
        <div class="my-auto w-100">
            <?= view('partials/autenticacao_topo', ['titulo' => 'Link inválido', 'orientacao' => 'Este link de recuperação não vale mais.']) ?>

            <div class="alert alert-warning small" role="alert">
                O link pode ter expirado (vale por 1 hora), já ter sido usado ou ter sido substituído por um pedido mais novo.
            </div>

            <div class="d-grid mb-3">
                <a href="<?= esc(url_to('senha.recuperar'), 'attr') ?>" class="btn btn-primary py-2 fw-semibold">Pedir um novo link</a>
            </div>

            <p class="text-center small mb-0">
                <a href="<?= esc(url_to('login'), 'attr') ?>">Voltar para o login</a>
            </p>
        </div>

        <?= $this->include('partials/autenticacao_rodape') ?>
    </div>

    <?= $this->include('partials/autenticacao_apresentacao') ?>
</main>
<?= $this->endSection() ?>

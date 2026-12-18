<?= $this->extend('layouts/autenticacao') ?>

<?= $this->section('titulo') ?>Verifique seu e-mail<?= $this->endSection() ?>

<?= $this->section('conteudo') ?>
<main class="content-wrapper full-page-wrapper auth login-2 login-bg p-0 d-flex flex-wrap align-items-stretch">
    <div class="card login-cartao col-12 col-md-5 col-lg-4 d-flex flex-column justify-content-between p-4 p-xl-5 border-0 shadow-lg">
        <div class="my-auto w-100">
            <?= view('partials/autenticacao_topo', ['titulo' => 'Verifique seu e-mail', 'orientacao' => 'Se houver uma conta ativa com esse e-mail, enviamos um link para criar uma nova senha.']) ?>

            <div class="alert alert-info small" role="status">
                O link vale por 1 hora e só pode ser usado uma vez. Se não chegar em alguns minutos,
                confira a caixa de spam ou peça de novo.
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

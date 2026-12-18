<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <?= csrf_meta() ?>
    <title><?= $this->renderSection('titulo') ?> | Sistema de Acesso</title>
    <link rel="shortcut icon" href="<?= esc(asset_versionado('images/logo-ifro-mini.jpg'), 'attr') ?>">

    <link rel="stylesheet" href="<?= esc(asset_versionado('vendor/mdi/css/materialdesignicons.min.css'), 'attr') ?>">
    <link rel="stylesheet" href="<?= esc(asset_versionado('vendor/css/vendor.bundle.base.css'), 'attr') ?>">
    <link rel="stylesheet" href="<?= esc(asset_versionado('css/modern-vertical/style.css'), 'attr') ?>">
    <link rel="stylesheet" href="<?= esc(asset_versionado('css/custom.css'), 'attr') ?>">
    <?= $this->renderSection('estilos') ?>
</head>
<body>
    <div class="container-scroller">
        <?= $this->include('partials/menu') ?>

        <div class="container-fluid page-body-wrapper">
            <?= $this->include('partials/cabecalho') ?>

            <div class="main-panel">
                <main class="content-wrapper">
                    <?= $this->include('partials/mensagens') ?>
                    <?= $this->renderSection('conteudo') ?>
                </main>

                <?= $this->include('partials/rodape') ?>
            </div>
        </div>
    </div>

    <script src="<?= esc(asset_versionado('vendor/js/vendor.bundle.base.js'), 'attr') ?>"></script>
    <script src="<?= esc(asset_versionado('js/off-canvas.js'), 'attr') ?>"></script>
    <script src="<?= esc(asset_versionado('js/hoverable-collapse.js'), 'attr') ?>"></script>
    <script src="<?= esc(asset_versionado('js/misc.js'), 'attr') ?>"></script>
    <script src="<?= esc(asset_versionado('js/custom.js'), 'attr') ?>"></script>
    <?= $this->renderSection('scripts') ?>
</body>
</html>

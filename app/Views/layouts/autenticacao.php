<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <?= csrf_meta() ?>
    <title><?= $this->renderSection('titulo') ?> | Sistema de Acesso</title>
    <link rel="shortcut icon" href="<?= esc(asset_versionado('images/logo-ifro-mini.jpg'), 'attr') ?>">

    <link rel="stylesheet" href="<?= esc(asset_versionado('vendor/mdi/css/materialdesignicons.min.css'), 'attr') ?>">
    <link rel="stylesheet" href="<?= esc(asset_versionado('css/modern-vertical/style.css'), 'attr') ?>">
    <link rel="stylesheet" href="<?= esc(asset_versionado('css/custom.css'), 'attr') ?>">
    <?= $this->renderSection('estilos') ?>
</head>
<body>
    <div class="container-scroller">
        <div class="container-fluid page-body-wrapper full-page-wrapper">
            <div class="row w-100 m-0">
                <?= $this->renderSection('conteudo') ?>
            </div>
        </div>
    </div>

    <?= $this->renderSection('scripts') ?>
</body>
</html>

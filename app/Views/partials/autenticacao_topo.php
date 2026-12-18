<?php
/**
 * Topo do cartão das telas sem login: logo, título, orientação e mensagens.
 *
 * @var string $titulo
 * @var string $orientacao
 */
?>
<div class="mb-4 text-center">
    <div class="d-flex align-items-center justify-content-center mb-3">
        <img src="<?= esc(asset_versionado('images/logo-ifro-mini.jpg'), 'attr') ?>" alt="Logo do IFRO" class="login-logo me-2">
        <div class="text-start">
            <p class="h4 text-white mb-0 fw-bold">Sistema de Acesso</p>
            <small class="text-muted">IFRO Campus Porto Velho Calama</small>
        </div>
    </div>
    <h1 class="h3 card-title mb-1 text-light"><?= esc($titulo) ?></h1>
    <p class="text-muted small mb-3"><?= esc($orientacao) ?></p>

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

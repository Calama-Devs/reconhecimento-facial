<?php $itensMenu ??= []; ?>
<nav class="sidebar sidebar-offcanvas" id="sidebar" aria-label="Menu principal">
    <div class="sidebar-brand-wrapper d-none d-lg-flex align-items-center justify-content-center fixed-top">
        <a class="sidebar-brand brand-logo" href="<?= esc(url_to('painel'), 'attr') ?>">
            <img src="<?= esc(asset_versionado('images/logo-ifro.png'), 'attr') ?>" alt="IFRO">
        </a>
        <a class="sidebar-brand brand-logo-mini" href="<?= esc(url_to('painel'), 'attr') ?>">
            <img src="<?= esc(asset_versionado('images/logo-ifro-mini.jpg'), 'attr') ?>" alt="IFRO">
        </a>
    </div>

    <ul class="nav">
        <?php foreach ($itensMenu as $item) : ?>
            <?php if ($item['categoria'] !== null) : ?>
                <li class="nav-item nav-category">
                    <span class="nav-link"><?= esc($item['categoria']) ?></span>
                </li>
            <?php endif ?>

            <li class="nav-item menu-items<?= $item['ativo'] ? ' active' : '' ?>">
                <a class="nav-link" href="<?= esc($item['url'], 'attr') ?>"<?= $item['ativo'] ? ' aria-current="page"' : '' ?>>
                    <span class="menu-icon"><i class="<?= esc($item['icone'], 'attr') ?>" aria-hidden="true"></i></span>
                    <span class="menu-title"><?= esc($item['titulo']) ?></span>
                </a>
            </li>
        <?php endforeach ?>
    </ul>
</nav>

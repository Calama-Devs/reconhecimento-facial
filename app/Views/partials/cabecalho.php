<?php $nomeConta ??= null; ?>
<nav class="navbar p-0 fixed-top d-flex flex-row" aria-label="Barra superior">
    <div class="navbar-brand-wrapper d-flex d-lg-none align-items-center justify-content-center">
        <a class="navbar-brand brand-logo-mini" href="<?= esc(url_to('painel'), 'attr') ?>">
            <img src="<?= esc(asset_versionado('images/logo-ifro-mini.jpg'), 'attr') ?>" alt="IFRO">
        </a>
    </div>
    <div class="navbar-menu-wrapper flex-grow d-flex align-items-stretch">
        <button class="navbar-toggler align-self-center" type="button" data-toggle="minimize" aria-label="Recolher ou expandir o menu">
            <span class="mdi mdi-menu" aria-hidden="true"></span>
        </button>

        <ul class="navbar-nav navbar-nav-right">
            <?php if ($nomeConta !== null) : ?>
                <li class="nav-item dropdown">
                    <button class="nav-link btn btn-link border-0" id="menu-conta" type="button"
                            data-bs-toggle="dropdown" aria-expanded="false" aria-label="Menu da conta">
                        <span class="navbar-profile d-flex align-items-center">
                            <i class="mdi mdi-account-circle mdi-24px me-1" aria-hidden="true"></i>
                            <span class="navbar-profile-name text-truncate d-none d-sm-inline-block"><?= esc($nomeConta) ?></span>
                            <i class="mdi mdi-menu-down d-none d-sm-inline-block" aria-hidden="true"></i>
                        </span>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end navbar-dropdown preview-list" aria-labelledby="menu-conta">
                        <h6 class="p-3 mb-0">Conta</h6>
                        <div class="dropdown-divider"></div>
                        <a class="dropdown-item preview-item" href="<?= esc(url_to('senha.index'), 'attr') ?>">
                            <div class="preview-thumbnail">
                                <div class="preview-icon bg-dark rounded-circle">
                                    <i class="mdi mdi-lock-reset text-primary" aria-hidden="true"></i>
                                </div>
                            </div>
                            <div class="preview-item-content">
                                <p class="preview-subject mb-1">Minha senha</p>
                            </div>
                        </a>
                        <div class="dropdown-divider"></div>
                        <form action="<?= esc(url_to('logout'), 'attr') ?>" method="post">
                            <?= csrf_field() ?>
                            <button type="submit" id="botao-sair" class="dropdown-item preview-item">
                                <div class="preview-thumbnail">
                                    <div class="preview-icon bg-dark rounded-circle">
                                        <i class="mdi mdi-logout text-danger" aria-hidden="true"></i>
                                    </div>
                                </div>
                                <div class="preview-item-content">
                                    <p class="preview-subject mb-1">Sair</p>
                                </div>
                            </button>
                        </form>
                    </div>
                </li>
            <?php endif ?>
        </ul>

        <button class="navbar-toggler navbar-toggler-right d-lg-none align-self-center" type="button" data-toggle="offcanvas" aria-label="Abrir menu lateral">
            <span class="mdi mdi-format-line-spacing" aria-hidden="true"></span>
        </button>
    </div>
</nav>

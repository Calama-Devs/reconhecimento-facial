<?php
// Mensagens de flash: success, error, errors (lista de validação) e message (do Shield).
$alertas = [
    ['classe' => 'success', 'icone' => 'mdi-check-circle', 'itens' => (array) (session('success') ?? [])],
    ['classe' => 'danger', 'icone' => 'mdi-alert-circle', 'itens' => array_merge((array) (session('error') ?? []), (array) (session('errors') ?? []))],
    ['classe' => 'info', 'icone' => 'mdi-information-outline', 'itens' => (array) (session('message') ?? [])],
];
?>
<?php foreach ($alertas as $alerta) : ?>
    <?php if ($alerta['itens'] !== []) : ?>
        <div class="alert alert-<?= $alerta['classe'] ?> alert-dismissible fade show d-flex align-items-start" role="alert">
            <i class="mdi <?= $alerta['icone'] ?> me-2 fs-5" aria-hidden="true"></i>
            <div class="flex-grow-1">
                <?php if (count($alerta['itens']) === 1) : ?>
                    <?= esc((string) reset($alerta['itens'])) ?>
                <?php else : ?>
                    <ul class="mb-0 ps-3">
                        <?php foreach ($alerta['itens'] as $texto) : ?>
                            <li><?= esc((string) $texto) ?></li>
                        <?php endforeach ?>
                    </ul>
                <?php endif ?>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
        </div>
    <?php endif ?>
<?php endforeach ?>

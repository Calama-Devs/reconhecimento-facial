<?php
/**
 * @var array<string, mixed>       $pessoa
 * @var int                        $fotosAtuais
 * @var \Config\CadastroRosto      $regras
 */
$ativa         = $pessoa['situacao'] === 'ativa';
$cabe          = $ativa && $fotosAtuais + $regras->fotosPorCadastro <= $regras->maximoFotosPorPessoa;
$identificacao = $pessoa['matricula'] ?? $pessoa['siape'] ?? null;
$tipo          = \App\Models\PessoaModel::TIPOS[$pessoa['tipo']] ?? $pessoa['tipo'];
?>
<?= $this->extend('layouts/principal') ?>

<?= $this->section('titulo') ?>Cadastro de rosto<?= $this->endSection() ?>

<?= $this->section('conteudo') ?>
<div class="page-header">
    <h1 class="h3 page-title">Cadastro de rosto</h1>
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= esc(url_to('painel'), 'attr') ?>">Painel</a></li>
            <li class="breadcrumb-item"><a href="<?= esc(url_to('pessoas.index'), 'attr') ?>">Pessoas</a></li>
            <li class="breadcrumb-item active" aria-current="page">Cadastro de rosto</li>
        </ol>
    </nav>
</div>

<div class="row">
    <div class="col-12 col-xl-7 grid-margin stretch-card">
        <div class="card">
            <div class="card-body">
                <h2 class="h4 card-title">Câmera</h2>
                <?php // No celular o cartão da pessoa fica escondido: o essencial aparece aqui, acima da câmera. ?>
                <p class="d-xl-none mb-3">
                    <strong><?= esc($pessoa['nome']) ?></strong><br>
                    <span class="text-muted">
                        <?= esc($tipo) ?><?= $identificacao !== null ? ' · ' . esc((string) $identificacao) : '' ?>
                        · <?= esc((string) $fotosAtuais) ?> de <?= esc((string) $regras->maximoFotosPorPessoa) ?> fotos
                    </span>
                </p>

                <?php if (! $ativa) : ?>
                    <div class="alert alert-warning mb-0" role="alert">
                        Esta pessoa está inativa. Reative o cadastro dela antes de cadastrar o rosto.
                    </div>
                <?php elseif (! $cabe) : ?>
                    <div class="alert alert-warning mb-0" role="alert">
                        Esta pessoa já tem <?= esc((string) $fotosAtuais) ?> fotos, e o máximo é
                        <?= esc((string) $regras->maximoFotosPorPessoa) ?>. Exclua alguma antes de cadastrar novas.
                    </div>
                <?php else : ?>
                    <div id="cadastro-rosto"
                         data-url-avaliar="<?= esc(url_to('rostos.avaliar', $pessoa['id']), 'attr') ?>"
                         data-url-salvar="<?= esc(url_to('rostos.salvar', $pessoa['id']), 'attr') ?>"
                         data-fotos="<?= esc((string) $regras->fotosPorCadastro, 'attr') ?>"
                         data-detector-js="<?= esc(asset_versionado('vendor/mediapipe/wasm/vision_wasm_internal.js'), 'attr') ?>"
                         data-detector-wasm="<?= esc(asset_versionado('vendor/mediapipe/wasm/vision_wasm_internal.wasm'), 'attr') ?>"
                         data-detector-modelo="<?= esc(asset_versionado('vendor/mediapipe/blaze_face_short_range.tflite'), 'attr') ?>">

                        <div class="rosto-camera">
                            <video id="rosto-video" playsinline muted aria-label="Imagem da câmera"></video>
                            <canvas id="rosto-guia" aria-hidden="true"></canvas>
                        </div>

                        <p id="rosto-orientacao" class="rosto-orientacao" role="status" aria-live="polite"
                           data-situacao="aguarde">Preparando a câmera...</p>

                        <div class="text-center">
                            <button type="button" id="rosto-abrir" class="btn btn-primary btn-icon-text d-none">
                                <i class="mdi mdi-camera btn-icon-prepend" aria-hidden="true"></i> Abrir a câmera
                            </button>
                        </div>
                    </div>
                    <noscript>
                        <div class="alert alert-warning mt-3" role="alert">Esta tela precisa de JavaScript ligado.</div>
                    </noscript>
                <?php endif ?>
            </div>
        </div>
    </div>

    <div class="col-12 col-xl-5 grid-margin">
        <div class="card mb-4 d-none d-xl-block">
            <div class="card-body">
                <h2 class="h4 card-title"><?= esc($pessoa['nome']) ?></h2>
                <p class="mb-1 text-muted">
                    <?= esc($tipo) ?>
                    <?php if ($identificacao !== null) : ?>
                        · <?= esc((string) $identificacao) ?>
                    <?php endif ?>
                </p>
                <p class="mb-0">
                    Fotos já cadastradas: <?= esc((string) $fotosAtuais) ?>
                    de no máximo <?= esc((string) $regras->maximoFotosPorPessoa) ?>.
                </p>
            </div>
        </div>

        <?php if ($cabe) : ?>
            <div class="card mb-4" id="rosto-capturadas">
                <div class="card-body">
                    <h2 class="h4 card-title">
                        Fotos capturadas: <span id="rosto-contagem">0</span> de <?= esc((string) $regras->fotosPorCadastro) ?>
                    </h2>
                    <div id="rosto-fotos" class="rosto-fotos"></div>
                    <div class="d-flex flex-wrap gap-2 mt-3 acoes">
                        <button type="button" id="rosto-salvar" class="btn btn-primary btn-icon-text" disabled>
                            <i class="mdi mdi-content-save btn-icon-prepend" aria-hidden="true"></i> Salvar fotos
                        </button>
                        <button type="button" id="rosto-recomecar" class="btn btn-secondary" disabled>Recomeçar</button>
                        <a href="<?= esc(url_to('pessoas.index'), 'attr') ?>" class="btn btn-outline-light">Cancelar</a>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-body">
                    <h2 class="h4 card-title">Para sair bem na foto</h2>
                    <ul class="mb-0 ps-3">
                        <li>Lugar bem iluminado, com a luz de frente, não atrás.</li>
                        <li>Sem boné, capuz, máscara ou óculos escuros.</li>
                        <li>Olhe de frente para a câmera, com o rosto dentro do oval.</li>
                        <li>As fotos são tiradas sozinhas quando o oval fica verde.</li>
                    </ul>
                </div>
            </div>
        <?php endif ?>
    </div>
</div>
<?= $this->endSection() ?>

<?php if ($cabe) : ?>
    <?= $this->section('scripts') ?>
    <script src="<?= esc(asset_versionado('vendor/mediapipe/vision_bundle.js'), 'attr') ?>"></script>
    <script src="<?= esc(asset_versionado('js/rosto/camera.js'), 'attr') ?>"></script>
    <script src="<?= esc(asset_versionado('js/rosto/cadastrar.js'), 'attr') ?>"></script>
    <?= $this->endSection() ?>
<?php endif ?>

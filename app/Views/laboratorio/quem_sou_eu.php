<?php
/**
 * @var \Config\Reconhecimento $regra
 */
?>
<?= $this->extend('layouts/principal') ?>

<?= $this->section('titulo') ?>Quem sou eu?<?= $this->endSection() ?>

<?= $this->section('conteudo') ?>
<div class="page-header">
    <h1 class="h3 page-title">Quem sou eu?</h1>
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= esc(url_to('painel'), 'attr') ?>">Painel</a></li>
            <li class="breadcrumb-item active" aria-current="page">Quem sou eu?</li>
        </ol>
    </nav>
</div>

<div class="row">
    <div class="col-12 col-xl-7 grid-margin stretch-card">
        <div class="card">
            <div class="card-body">
                <h2 class="h4 card-title">Câmera</h2>

                <div id="quem-sou-eu"
                     data-url-identificar="<?= esc(url_to('laboratorio.identificar'), 'attr') ?>"
                     data-detector-js="<?= esc(asset_versionado('vendor/mediapipe/wasm/vision_wasm_internal.js'), 'attr') ?>"
                     data-detector-wasm="<?= esc(asset_versionado('vendor/mediapipe/wasm/vision_wasm_internal.wasm'), 'attr') ?>"
                     data-detector-modelo="<?= esc(asset_versionado('vendor/mediapipe/blaze_face_short_range.tflite'), 'attr') ?>">

                    <div class="rosto-camera">
                        <video id="rosto-video" playsinline muted aria-label="Imagem da câmera"></video>
                        <canvas id="rosto-guia" aria-hidden="true"></canvas>
                    </div>

                    <p id="rosto-orientacao" class="rosto-orientacao" role="status" aria-live="polite"
                       data-situacao="aguarde">Preparando a câmera...</p>

                    <?php // No celular o cartão Resultado fica abaixo da câmera: o resumo aparece aqui. ?>
                    <div class="lab-resumo d-xl-none" aria-hidden="true">
                        <p id="lab-resumo-decisao" class="lab-decisao" data-decisao="nenhuma">Nenhuma tentativa ainda.</p>
                        <p id="lab-resumo-detalhe" class="lab-resumo-detalhe text-muted mb-0"></p>
                    </div>

                    <div class="d-flex flex-wrap justify-content-center gap-2">
                        <button type="button" id="rosto-abrir" class="btn btn-primary btn-icon-text d-none">
                            <i class="mdi mdi-camera btn-icon-prepend" aria-hidden="true"></i> Abrir a câmera
                        </button>
                        <button type="button" id="lab-pausar" class="btn btn-secondary d-none">Pausar</button>
                    </div>
                </div>
                <noscript>
                    <div class="alert alert-warning mt-3" role="alert">Esta tela precisa de JavaScript ligado.</div>
                </noscript>
            </div>
        </div>
    </div>

    <div class="col-12 col-xl-5 grid-margin">
        <div class="card mb-4">
            <div class="card-body">
                <h2 class="h4 card-title">Resultado</h2>
                <p id="lab-decisao" class="lab-decisao" data-decisao="nenhuma" aria-live="polite">Nenhuma tentativa ainda.</p>
                <table class="table table-sm mb-0" aria-label="Pessoas mais parecidas">
                    <thead>
                        <tr>
                            <th scope="col">Pessoa mais parecida</th>
                            <th scope="col" class="d-none d-sm-table-cell">Tipo</th>
                            <th scope="col" class="text-end">Semelhança</th>
                        </tr>
                    </thead>
                    <tbody id="lab-candidatos">
                        <tr><td colspan="3" class="text-muted">—</td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-body">
                <h2 class="h4 card-title">Tempos (ms)</h2>
                <table class="table table-sm mb-0" aria-label="Tempo de cada etapa da última tentativa">
                    <tbody>
                        <tr><th scope="row">Navegador (recorte e compressão)</th><td class="text-end" data-tempo="navegador">—</td></tr>
                        <tr><th scope="row">Decodificação</th><td class="text-end" data-tempo="decodificacao">—</td></tr>
                        <tr><th scope="row">Detecção</th><td class="text-end" data-tempo="deteccao">—</td></tr>
                        <tr><th scope="row">Extração do vetor</th><td class="text-end" data-tempo="extracao">—</td></tr>
                        <tr><th scope="row">Busca no índice</th><td class="text-end" data-tempo="busca">—</td></tr>
                        <tr><th scope="row">Serviço facial (total)</th><td class="text-end" data-tempo="total">—</td></tr>
                        <tr><th scope="row">Chamada ao serviço, vista do PHP</th><td class="text-end" data-tempo="chamada">—</td></tr>
                        <tr><th scope="row">Servidor (PHP, decisão e registro)</th><td class="text-end" data-tempo="php">—</td></tr>
                        <tr><th scope="row">Do envio à resposta</th><td class="text-end" data-tempo="ida_e_volta">—</td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-body">
                <h2 class="h4 card-title">Regra de decisão</h2>
                <p class="text-muted">
                    Reconhece quando a maior semelhança passa do limiar e supera a da segunda pessoa pela margem.
                    Os valores mudados aqui valem só nesta tela e ficam registrados em cada tentativa.
                </p>
                <div class="row g-2">
                    <div class="col-6">
                        <label for="lab-limiar" class="form-label">Limiar</label>
                        <input type="number" id="lab-limiar" name="limiar" class="form-control" min="0" max="1" step="0.005"
                               value="<?= esc(number_format($regra->limiar, 3, '.', ''), 'attr') ?>"
                               data-padrao="<?= esc(number_format($regra->limiar, 3, '.', ''), 'attr') ?>">
                    </div>
                    <div class="col-6">
                        <label for="lab-margem" class="form-label">Margem</label>
                        <input type="number" id="lab-margem" name="margem" class="form-control" min="0" max="0.5" step="0.005"
                               value="<?= esc(number_format($regra->margem, 3, '.', ''), 'attr') ?>"
                               data-padrao="<?= esc(number_format($regra->margem, 3, '.', ''), 'attr') ?>">
                    </div>
                </div>
                <button type="button" id="lab-restaurar" class="btn btn-outline-light btn-sm mt-3">Voltar ao padrão</button>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= esc(asset_versionado('vendor/mediapipe/vision_bundle.js'), 'attr') ?>"></script>
<script src="<?= esc(asset_versionado('js/rosto/camera.js'), 'attr') ?>"></script>
<script src="<?= esc(asset_versionado('js/laboratorio/quem_sou_eu.js'), 'attr') ?>"></script>
<?= $this->endSection() ?>

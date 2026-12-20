<?php
/**
 * @var array<string, mixed>             $pessoa
 * @var list<array<string, mixed>>       $fotos
 * @var bool                             $podeExcluir
 * @var bool                             $podeCadastrar
 */
$origens = \App\Models\FotoFacialModel::ORIGENS;
?>
<?= $this->extend('layouts/principal') ?>

<?= $this->section('titulo') ?>Fotos de rosto<?= $this->endSection() ?>

<?= $this->section('conteudo') ?>
<div class="page-header">
    <h1 class="h3 page-title">Fotos de rosto</h1>
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= esc(url_to('painel'), 'attr') ?>">Painel</a></li>
            <li class="breadcrumb-item"><a href="<?= esc(url_to('pessoas.index'), 'attr') ?>">Pessoas</a></li>
            <li class="breadcrumb-item active" aria-current="page"><?= esc($pessoa['nome']) ?></li>
        </ol>
    </nav>
</div>

<div class="row">
    <div class="col-12 grid-margin stretch-card">
        <div class="card">
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
                    <div>
                        <h2 class="h4 card-title mb-1"><?= esc($pessoa['nome']) ?></h2>
                        <p class="text-muted mb-0">
                            <?= esc((string) count($fotos)) ?> foto(s). Cada foto aberta nesta tela fica registrada na auditoria.
                        </p>
                    </div>
                    <div class="d-flex flex-wrap gap-2 acoes">
                        <?php if ($podeCadastrar) : ?>
                            <a href="<?= esc(url_to('rostos.cadastrar', $pessoa['id']), 'attr') ?>" class="btn btn-primary btn-icon-text">
                                <i class="mdi mdi-camera btn-icon-prepend" aria-hidden="true"></i> Cadastrar fotos
                            </a>
                        <?php endif ?>
                        <?php if ($podeExcluir && $fotos !== []) : ?>
                            <form action="<?= esc(url_to('fotos.excluirTodas', $pessoa['id']), 'attr') ?>" method="post"
                                  data-confirmar="Excluir todas as fotos de rosto desta pessoa? Os arquivos e vetores são apagados de vez.">
                                <?= csrf_field() ?>
                                <button type="submit" class="btn btn-outline-danger btn-icon-text">
                                    <i class="mdi mdi-delete btn-icon-prepend" aria-hidden="true"></i> Excluir todas
                                </button>
                            </form>
                        <?php endif ?>
                    </div>
                </div>

                <?php if ($fotos === []) : ?>
                    <p class="text-muted mb-0">Esta pessoa não tem fotos de rosto.</p>
                <?php else : ?>
                    <div class="fotos-galeria">
                        <?php foreach ($fotos as $numero => $foto) : ?>
                            <figure class="fotos-item">
                                <img src="<?= esc(url_to('fotos.imagem', $pessoa['id'], $foto['id']), 'attr') ?>" loading="lazy"
                                     alt="Foto <?= esc((string) ($numero + 1), 'attr') ?> de rosto de <?= esc($pessoa['nome'], 'attr') ?>">
                                <figcaption>
                                    <span class="d-block"><?= esc(date('d/m/Y H:i', strtotime($foto['created_at']))) ?></span>
                                    <span class="d-block text-muted">
                                        <?= esc($origens[$foto['origem']] ?? $foto['origem']) ?>
                                        <?php if (isset($foto['qualidade']['nitidez'])) : ?>
                                            · nitidez <?= esc((string) round((float) $foto['qualidade']['nitidez'])) ?>
                                        <?php endif ?>
                                    </span>
                                    <?php if ($podeExcluir) : ?>
                                        <form action="<?= esc(url_to('fotos.excluir', $pessoa['id'], $foto['id']), 'attr') ?>" method="post"
                                              class="mt-2" data-confirmar="Excluir esta foto? O arquivo e o vetor são apagados de vez.">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-sm btn-outline-danger">
                                                Excluir<span class="visually-hidden"> foto <?= esc((string) ($numero + 1)) ?></span>
                                            </button>
                                        </form>
                                    <?php endif ?>
                                </figcaption>
                            </figure>
                        <?php endforeach ?>
                    </div>
                <?php endif ?>

                <a href="<?= esc(url_to('pessoas.index'), 'attr') ?>" class="btn btn-secondary mt-4">Voltar</a>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

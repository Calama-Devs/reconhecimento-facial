<?= $this->extend('layouts/principal') ?>

<?= $this->section('titulo') ?>Nova pessoa<?= $this->endSection() ?>

<?= $this->section('conteudo') ?>
<div class="page-header">
    <h1 class="h3 page-title">Nova pessoa</h1>
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= esc(url_to('painel'), 'attr') ?>">Painel</a></li>
            <li class="breadcrumb-item"><a href="<?= esc(url_to('pessoas.index'), 'attr') ?>">Pessoas</a></li>
            <li class="breadcrumb-item active" aria-current="page">Nova pessoa</li>
        </ol>
    </nav>
</div>

<div class="row">
    <div class="col-12 col-lg-8 col-xl-6 grid-margin stretch-card">
        <div class="card">
            <div class="card-body">
                <form action="<?= esc(url_to('pessoas.criar'), 'attr') ?>" method="post" id="formulario-pessoa">
                    <?= csrf_field() ?>

                    <?= view('pessoa/campos', [
                        'tipos'   => $tipos,
                        'valores' => [
                            'tipo'      => old('tipo') ?? 'aluno',
                            'nome'      => old('nome') ?? '',
                            'matricula' => old('matricula') ?? '',
                            'siape'     => old('siape') ?? '',
                        ],
                    ]) ?>

                    <div class="d-flex gap-2 mt-4 acoes">
                        <button type="submit" class="btn btn-primary btn-icon-text">
                            <i class="mdi mdi-content-save btn-icon-prepend" aria-hidden="true"></i> Cadastrar
                        </button>
                        <a href="<?= esc(url_to('pessoas.index'), 'attr') ?>" class="btn btn-secondary">Cancelar</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= esc(asset_versionado('js/pessoa/formulario.js'), 'attr') ?>"></script>
<?= $this->endSection() ?>

<?= $this->extend('layouts/principal') ?>

<?= $this->section('titulo') ?>Editar pessoa<?= $this->endSection() ?>

<?= $this->section('conteudo') ?>
<div class="page-header">
    <h1 class="h3 page-title">Editar pessoa</h1>
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= esc(url_to('painel'), 'attr') ?>">Painel</a></li>
            <li class="breadcrumb-item"><a href="<?= esc(url_to('pessoas.index'), 'attr') ?>">Pessoas</a></li>
            <li class="breadcrumb-item active" aria-current="page"><?= esc($pessoa['nome']) ?></li>
        </ol>
    </nav>
</div>

<div class="row">
    <div class="col-12 col-lg-8 col-xl-6 grid-margin stretch-card">
        <div class="card">
            <div class="card-body">
                <form action="<?= esc(url_to('pessoas.atualizar', $pessoa['id']), 'attr') ?>" method="post" id="formulario-pessoa">
                    <?= csrf_field() ?>

                    <?= view('pessoa/campos', [
                        'tipos'   => $tipos,
                        'valores' => [
                            'tipo'      => old('tipo') ?? $pessoa['tipo'],
                            'nome'      => old('nome') ?? $pessoa['nome'],
                            'matricula' => old('matricula') ?? ($pessoa['matricula'] ?? ''),
                            'siape'     => old('siape') ?? ($pessoa['siape'] ?? ''),
                        ],
                    ]) ?>

                    <?php $situacaoAtual = old('situacao') ?? $pessoa['situacao']; ?>
                    <div class="mb-3">
                        <label for="situacao" class="form-label">Situação</label>
                        <select class="form-select" id="situacao" name="situacao" aria-describedby="ajuda-situacao" required>
                            <?php foreach ($situacoes as $valor => $rotulo) : ?>
                                <option value="<?= esc($valor, 'attr') ?>"<?= $situacaoAtual === $valor ? ' selected' : '' ?>><?= esc($rotulo) ?></option>
                            <?php endforeach ?>
                        </select>
                        <div id="ajuda-situacao" class="form-text">Pessoa inativa não é reconhecida nos pontos de controle.</div>
                    </div>

                    <div class="d-flex gap-2 mt-4 acoes">
                        <button type="submit" class="btn btn-primary btn-icon-text">
                            <i class="mdi mdi-content-save btn-icon-prepend" aria-hidden="true"></i> Salvar
                        </button>
                        <a href="<?= esc(url_to('pessoas.index'), 'attr') ?>" class="btn btn-secondary">Voltar</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <?php if ($podeExcluir) : ?>
        <div class="col-12 col-lg-4 col-xl-6 grid-margin stretch-card">
            <div class="card">
                <div class="card-body">
                    <h2 class="h4 card-title">Excluir pessoa</h2>
                    <p>
                        A pessoa sai das listas e as <?= esc((string) $fotos) ?> foto(s) de rosto dela, com os vetores,
                        são apagadas de vez. Para só impedir o acesso, mude a situação para inativa.
                    </p>
                    <form action="<?= esc(url_to('pessoas.excluir', $pessoa['id']), 'attr') ?>" method="post"
                          data-confirmar="Excluir esta pessoa e apagar de vez as fotos e os vetores faciais dela?">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-danger btn-icon-text">
                            <i class="mdi mdi-delete btn-icon-prepend" aria-hidden="true"></i> Excluir pessoa
                        </button>
                    </form>
                </div>
            </div>
        </div>
    <?php endif ?>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= esc(asset_versionado('js/pessoa/formulario.js'), 'attr') ?>"></script>
<?= $this->endSection() ?>

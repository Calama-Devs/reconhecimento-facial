<?php
/**
 * Campos comuns do cadastro e da edição de pessoa.
 *
 * @var array<string, string>            $tipos
 * @var array<string, mixed>              $valores tipo, nome, matricula, siape
 */
$tipoAtual = (string) $valores['tipo'];
?>
<fieldset class="mb-3">
    <legend class="form-label fs-6">Tipo</legend>
    <?php foreach ($tipos as $valor => $rotulo) : ?>
        <div class="form-check form-check-inline">
            <input class="form-check-input" type="radio" name="tipo" id="tipo-<?= esc($valor, 'attr') ?>"
                   value="<?= esc($valor, 'attr') ?>"<?= $tipoAtual === $valor ? ' checked' : '' ?> required>
            <label class="form-check-label" for="tipo-<?= esc($valor, 'attr') ?>"><?= esc($rotulo) ?></label>
        </div>
    <?php endforeach ?>
</fieldset>

<div class="mb-3">
    <label for="nome" class="form-label">Nome completo</label>
    <input type="text" class="form-control" id="nome" name="nome" value="<?= esc((string) $valores['nome'], 'attr') ?>"
           minlength="3" maxlength="150" autocomplete="off" required>
</div>

<div class="mb-3" data-campo-do-tipo="aluno">
    <label for="matricula" class="form-label">Matrícula</label>
    <input type="text" class="form-control" id="matricula" name="matricula" value="<?= esc((string) $valores['matricula'], 'attr') ?>"
           minlength="4" maxlength="30" pattern="[A-Za-z0-9]+" autocomplete="off" aria-describedby="ajuda-matricula">
    <div id="ajuda-matricula" class="form-text">A mesma matrícula do aluno no RIF. Só letras e números.</div>
</div>

<div class="mb-3" data-campo-do-tipo="servidor">
    <label for="siape" class="form-label">SIAPE</label>
    <input type="text" class="form-control" id="siape" name="siape" value="<?= esc((string) $valores['siape'], 'attr') ?>"
           inputmode="numeric" pattern="[0-9]{5,8}" maxlength="8" autocomplete="off" aria-describedby="ajuda-siape">
    <div id="ajuda-siape" class="form-text">Matrícula SIAPE do servidor, só números.</div>
</div>

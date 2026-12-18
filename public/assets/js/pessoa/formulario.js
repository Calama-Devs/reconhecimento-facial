/**
 * Mostra só o campo-chave do tipo escolhido (matrícula para aluno, SIAPE para servidor)
 * e o torna obrigatório. Sem JavaScript, os dois campos aparecem e o servidor confere.
 */
$(function () {
    'use strict';

    var $formulario = $('#formulario-pessoa');

    function atualizarCampos() {
        var tipo = $formulario.find('input[name="tipo"]:checked').val();

        $formulario.find('[data-campo-do-tipo]').each(function () {
            var $grupo = $(this);
            var doTipo = $grupo.data('campoDoTipo') === tipo;

            $grupo.toggleClass('d-none', !doTipo);
            $grupo.find('input').prop('required', doTipo).prop('disabled', !doTipo);
        });
    }

    $formulario.on('change', 'input[name="tipo"]', atualizarCampos);
    atualizarCampos();
});

/**
 * Pede confirmação antes de enviar os formulários marcados com data-confirmar.
 */
$(function () {
    'use strict';

    $('form[data-confirmar]').on('submit', function (evento) {
        if (!window.confirm($(this).data('confirmar'))) {
            evento.preventDefault();
        }
    });
});

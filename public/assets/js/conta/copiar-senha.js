/**
 * Botão "Copiar" da senha temporária: copia o valor do campo indicado em data-alvo.
 */
$(function () {
    'use strict';

    $('#copiar-senha').on('click', function () {
        const $botao = $(this);
        const campo = document.getElementById($botao.data('alvo'));

        if (!campo || !navigator.clipboard) {
            campo?.select();
            return;
        }

        navigator.clipboard.writeText(campo.value).then(function () {
            $botao.find('i').removeClass('mdi-content-copy').addClass('mdi-check');
        });
    });
});

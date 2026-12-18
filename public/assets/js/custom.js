(function ($) {
    'use strict';

    // Envia o token CSRF (meta gerada por csrf_meta()) em toda requisição AJAX.
    // Lê a meta a cada envio, porque o token muda depois de cada formulário.
    function obterTokenCsrf() {
        var conteudo = $('meta[name="X-CSRF-TOKEN"]').attr('content');

        return typeof conteudo === 'string' && conteudo.trim() !== '' ? conteudo.trim() : null;
    }

    $(document).ajaxSend(function (evento, requisicao) {
        var token = obterTokenCsrf();

        if (token !== null) {
            requisicao.setRequestHeader('X-CSRF-TOKEN', token);
        }
    });
})(jQuery);

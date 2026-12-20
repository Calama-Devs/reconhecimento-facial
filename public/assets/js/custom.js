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

    // As respostas AJAX que mudam o token o devolvem no mesmo cabeçalho; guarda o novo na meta.
    $(document).ajaxComplete(function (evento, requisicao) {
        var novo = requisicao.getResponseHeader('X-CSRF-TOKEN');

        if (typeof novo === 'string' && novo.trim() !== '') {
            $('meta[name="X-CSRF-TOKEN"]').attr('content', novo.trim());
        }
    });

    // No celular, o menu lateral aberto fecha ao tocar fora dele (o botão do cabeçalho só alterna).
    $(document).on('click', function (evento) {
        var $menu = $('.sidebar-offcanvas.active');

        if ($menu.length === 0 || $(evento.target).closest('.sidebar-offcanvas, [data-toggle="offcanvas"]').length) {
            return;
        }

        $menu.removeClass('active');
    });

    // Pede confirmação antes de enviar os formulários marcados com data-confirmar.
    $(document).on('submit', 'form[data-confirmar]', function (evento) {
        if (!window.confirm(String($(this).data('confirmar')))) {
            evento.preventDefault();
        }
    });
})(jQuery);

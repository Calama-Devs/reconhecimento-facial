(function ($) {
    'use strict';

    // Mostra ou esconde a senha digitada.
    $(function () {
        var $botao = $('#alternar-senha');
        var $senha = $('#password');

        $botao.on('click', function () {
            var estavaOculta = $senha.attr('type') === 'password';

            $senha.attr('type', estavaOculta ? 'text' : 'password');
            $botao.find('i').toggleClass('mdi-eye', !estavaOculta).toggleClass('mdi-eye-off', estavaOculta);
            $botao.attr('aria-label', estavaOculta ? 'Ocultar senha' : 'Mostrar senha');
        });
    });
})(jQuery);

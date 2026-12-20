/**
 * Laboratório "Quem sou eu?".
 *
 * Com o rosto enquadrado, envia um recorte de tempos em tempos e mostra a decisão, as pessoas mais
 * parecidas e o tempo de cada etapa. A imagem só vai ao servidor para a identificação; não é guardada.
 */
$(function () {
    'use strict';

    var $pagina = $('#quem-sou-eu');

    if ($pagina.length === 0) {
        return;
    }

    var REGRAS = {
        tamanhoMinimo: 0.2,
        tamanhoMaximo: 0.8,
        desvioDoCentro: 0.2,
        desvioFrontal: 0.3,
        inclinacaoMaxima: 15,
        quadrosEstaveis: 3,
        intervalo: 800, // ms entre uma resposta e o próximo envio
        margem: 0.6,
        ladoMaximo: 480
    };

    var DECISOES = {
        reconhecido: 'Reconhecido',
        ambiguo: 'Parecido com mais de uma pessoa',
        desconhecido: 'Não reconhecido',
        sem_rosto: 'Nenhum rosto na imagem'
    };

    var TIPOS = { aluno: 'Aluno', servidor: 'Servidor', visitante: 'Visitante' };

    var Facial = window.CameraFacial;
    var camera = new Facial.Camera({
        video: document.getElementById('rosto-video'),
        guia: document.getElementById('rosto-guia'),
        detectorJs: String($pagina.data('detectorJs')),
        detectorWasm: String($pagina.data('detectorWasm')),
        detectorModelo: String($pagina.data('detectorModelo'))
    });
    var urlIdentificar = String($pagina.data('urlIdentificar'));

    var $orientacao = $('#rosto-orientacao');
    var $abrir = $('#rosto-abrir');
    var $pausar = $('#lab-pausar');
    var $decisao = $('#lab-decisao');
    var $candidatos = $('#lab-candidatos');
    var $resumoDecisao = $('#lab-resumo-decisao');
    var $resumoDetalhe = $('#lab-resumo-detalhe');
    var $limiar = $('#lab-limiar');
    var $margem = $('#lab-margem');

    var ativo = false;
    var pausado = false;
    var aguardandoServidor = false;
    var proximoEnvio = 0;
    var estaveis = 0;

    function orientar(texto, situacao) {
        $orientacao.text(texto).attr('data-situacao', situacao);
    }

    function numero(valor, casas) {
        return Number(valor).toLocaleString('pt-BR', { minimumFractionDigits: casas, maximumFractionDigits: casas });
    }

    function parar() {
        ativo = false;
        camera.parar();
    }

    function abrirCamera() {
        $abrir.addClass('d-none');
        orientar('Abrindo a câmera...', 'aguarde');

        camera.abrir().then(function () {
            ativo = true;
            pausado = false;
            estaveis = 0;
            $pausar.text('Pausar').removeClass('d-none');
            orientar('Posicione o rosto dentro do oval.', 'aguarde');
            window.requestAnimationFrame(acompanhar);
        }).catch(function (erro) {
            window.console.error(erro);
            parar();
            orientar(Facial.mensagemDeErro(erro), 'erro');
            $abrir.removeClass('d-none');
        });
    }

    function acompanhar() {
        if (!ativo) {
            return;
        }

        var deteccoes = camera.detectar();

        if (deteccoes !== null) {
            avaliarQuadro(deteccoes);
        }

        window.requestAnimationFrame(acompanhar);
    }

    function avaliarQuadro(deteccoes) {
        var situacao = Facial.conferirEnquadramento(deteccoes, camera.largura(), camera.altura(), REGRAS);

        camera.desenharGuia(situacao.ok);

        if (pausado) {
            return;
        }

        if (!situacao.ok) {
            estaveis = 0;
            orientar(situacao.mensagem, 'aguarde');

            return;
        }

        estaveis += 1;

        if (aguardandoServidor || estaveis < REGRAS.quadrosEstaveis || performance.now() < proximoEnvio) {
            return;
        }

        orientar('Identificando...', 'bom');
        identificar(situacao.caixa);
    }

    function identificar(caixa) {
        var inicio = performance.now();
        var imagem = Facial.paraJpeg(camera.recortar(caixa, REGRAS.margem, REGRAS.ladoMaximo), 0.85);
        var navegador = performance.now() - inicio;
        var envio = performance.now();

        aguardandoServidor = true;

        Facial.enviar(urlIdentificar, [
            ['foto', imagem, 'rosto.jpg'],
            ['limiar', String($limiar.val())],
            ['margem', String($margem.val())],
            ['tempo_navegador', navegador.toFixed(2)]
        ]).done(function (resposta) {
            mostrarResultado(resposta, performance.now() - envio);
        }).fail(function (xhr) {
            mostrarErro(Facial.mensagemDoServidor(xhr));
        }).always(function () {
            aguardandoServidor = false;
            proximoEnvio = performance.now() + REGRAS.intervalo;
        });
    }

    function mostrarResultado(resposta, idaEVolta) {
        var texto = DECISOES[resposta.decisao] || resposta.mensagem;
        var primeiro = resposta.candidatos[0];

        $decisao.text(texto).attr('data-decisao', resposta.decisao);
        $resumoDecisao.text(texto).attr('data-decisao', resposta.decisao);
        $resumoDetalhe.text(primeiro
            ? primeiro.nome + ' · semelhança ' + numero(primeiro.similaridade, 3)
            : '');
        $candidatos.empty();

        if (resposta.candidatos.length === 0) {
            $candidatos.append($('<tr>').append($('<td>', { colspan: 3, 'class': 'text-muted' })
                .text(resposta.decisao === 'sem_rosto' ? '—' : 'Nenhuma pessoa no índice.')));
        }

        resposta.candidatos.forEach(function (candidato, indice) {
            var $linha = $('<tr>');

            $('<td>').text(candidato.nome).toggleClass('fw-bold', indice === 0
                && resposta.decisao === 'reconhecido').appendTo($linha);
            $('<td>', { 'class': 'd-none d-sm-table-cell' }).text(TIPOS[candidato.tipo] || candidato.tipo)
                .appendTo($linha);
            $('<td>', { 'class': 'text-end' }).text(numero(candidato.similaridade, 3)).appendTo($linha);
            $candidatos.append($linha);
        });

        mostrarTempos($.extend({}, resposta.tempos, { ida_e_volta: idaEVolta }));
        orientar('Última tentativa às ' + new Date().toLocaleTimeString('pt-BR') + '.', 'bom');
    }

    function mostrarTempos(tempos) {
        $('[data-tempo]').each(function () {
            var chave = $(this).data('tempo');

            $(this).text(typeof tempos[chave] === 'number' ? numero(tempos[chave], 1) : '—');
        });
    }

    function mostrarErro(mensagem) {
        $decisao.text(mensagem).attr('data-decisao', 'erro');
        $resumoDecisao.text(mensagem).attr('data-decisao', 'erro');
        $resumoDetalhe.text('');
        orientar(mensagem, 'erro');
    }

    function alternarPausa() {
        pausado = !pausado;
        $pausar.text(pausado ? 'Continuar' : 'Pausar');
        orientar(pausado ? 'Pausado.' : 'Posicione o rosto dentro do oval.', 'aguarde');
    }

    function restaurarRegra() {
        $limiar.val($limiar.data('padrao'));
        $margem.val($margem.data('padrao'));
    }

    $abrir.on('click', abrirCamera);
    $pausar.on('click', alternarPausa);
    $('#lab-restaurar').on('click', restaurarRegra);
    window.addEventListener('pagehide', parar);

    abrirCamera();
});

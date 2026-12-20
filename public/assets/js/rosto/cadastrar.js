/**
 * Cadastro de rosto.
 *
 * Abre a câmera e captura sozinho quando o rosto está centralizado, grande o bastante e de frente.
 * Cada captura vai ao servidor só para avaliação; com as fotos aceitas, quem cadastra confere e salva.
 * O servidor refaz toda a avaliação ao salvar: nada medido aqui é confiado.
 */
$(function () {
    'use strict';

    var $pagina = $('#cadastro-rosto');

    if ($pagina.length === 0) {
        return;
    }

    var REGRAS = {
        tamanhoMinimo: 0.28, // largura do rosto sobre a largura do vídeo
        tamanhoMaximo: 0.75,
        desvioDoCentro: 0.15, // distância do centro do rosto ao centro do vídeo
        desvioFrontal: 0.22, // nariz fora do meio dos olhos, sobre a distância entre os olhos
        inclinacaoMaxima: 12, // graus
        quadrosEstaveis: 6,
        intervaloEntreFotos: 900, // ms
        pausaDepoisDeRecusa: 1800, // ms, para dar tempo de ler o motivo
        margem: 0.6, // margem em volta do rosto no recorte enviado
        ladoMaximo: 720 // px do recorte enviado
    };

    var Facial = window.CameraFacial;
    var camera = new Facial.Camera({
        video: document.getElementById('rosto-video'),
        guia: document.getElementById('rosto-guia'),
        detectorJs: String($pagina.data('detectorJs')),
        detectorWasm: String($pagina.data('detectorWasm')),
        detectorModelo: String($pagina.data('detectorModelo'))
    });
    var urlAvaliar = String($pagina.data('urlAvaliar'));
    var urlSalvar = String($pagina.data('urlSalvar'));
    var totalDeFotos = Number($pagina.data('fotos')) || 3;

    var $orientacao = $('#rosto-orientacao');
    var $abrir = $('#rosto-abrir');
    var $contagem = $('#rosto-contagem');
    var $fotos = $('#rosto-fotos');
    var $salvar = $('#rosto-salvar');
    var $recomecar = $('#rosto-recomecar');

    var ativo = false;
    var ocupadoAte = 0;
    var aguardandoServidor = false;
    var estaveis = 0;
    var ultimaCaptura = 0;
    var aceitas = [];

    function orientar(texto, situacao) {
        $orientacao.text(texto).attr('data-situacao', situacao);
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
            estaveis = 0;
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

        if (aguardandoServidor || performance.now() < ocupadoAte) {
            return;
        }

        if (!situacao.ok) {
            estaveis = 0;
            orientar(situacao.mensagem, 'aguarde');

            return;
        }

        estaveis += 1;
        orientar('Fique parado...', 'bom');

        if (estaveis >= REGRAS.quadrosEstaveis && performance.now() - ultimaCaptura >= REGRAS.intervaloEntreFotos) {
            capturar(situacao.caixa);
        }
    }

    function capturar(caixa) {
        var tela = camera.recortar(caixa, REGRAS.margem, REGRAS.ladoMaximo);
        var miniatura = tela.toDataURL('image/jpeg', 0.85);

        aguardandoServidor = true;
        ultimaCaptura = performance.now();
        estaveis = 0;
        orientar('Conferindo a foto...', 'aguarde');
        enviarParaAvaliacao(Facial.paraJpeg(tela, 0.92), miniatura);
    }

    function enviarParaAvaliacao(imagem, miniatura) {
        Facial.enviar(urlAvaliar, [['foto', imagem, 'foto.jpg']]).done(function (resposta) {
            if (!ativo) {
                return;
            }

            if (!resposta.aceita) {
                ocupadoAte = performance.now() + REGRAS.pausaDepoisDeRecusa;
                orientar(resposta.mensagem, 'erro');

                return;
            }

            aceitas.push({ imagem: imagem, miniatura: miniatura, qualidade: resposta.qualidade });
            mostrarFoto(aceitas[aceitas.length - 1], aceitas.length);

            if (aceitas.length >= totalDeFotos) {
                concluirCaptura();

                return;
            }

            ocupadoAte = performance.now() + REGRAS.intervaloEntreFotos;
            orientar('Foto ' + aceitas.length + ' aceita. Continue olhando para a câmera.', 'bom');
        }).fail(function (xhr) {
            parar();
            orientar(Facial.mensagemDoServidor(xhr), 'erro');
            $recomecar.prop('disabled', false);
        }).always(function () {
            aguardandoServidor = false;
        });
    }

    function descreverQualidade(qualidade) {
        if (!qualidade) {
            return '';
        }

        return 'Rosto ' + qualidade.tamanho_rosto + ' px · nitidez ' + Math.round(qualidade.nitidez)
            + ' · inclinação ' + Math.round(Math.abs(qualidade.rotacao_graus)) + '°';
    }

    function mostrarFoto(foto, numero) {
        var $item = $('<figure>', { 'class': 'rosto-foto' });

        $('<img>', { src: foto.miniatura, alt: 'Foto ' + numero + ' capturada' }).appendTo($item);
        $('<figcaption>').text(descreverQualidade(foto.qualidade)).appendTo($item);
        $fotos.append($item);
        $contagem.text(String(aceitas.length));
    }

    function concluirCaptura() {
        camera.congelar();
        parar();
        orientar('Pronto. Confira as fotos capturadas e clique em Salvar fotos.', 'bom');
        $salvar.prop('disabled', false);
        $recomecar.prop('disabled', false);
        mostrarFotosCapturadas();
    }

    // No celular as fotos e o botão Salvar ficam abaixo da câmera: rola até eles quando a captura termina.
    function mostrarFotosCapturadas() {
        var cartao = document.getElementById('rosto-capturadas');

        if (!cartao || cartao.getBoundingClientRect().bottom <= window.innerHeight) {
            return;
        }

        cartao.scrollIntoView({ behavior: 'smooth', block: 'end' });
    }

    function recomecar() {
        parar();
        camera.limparGuia();
        aceitas = [];
        $fotos.empty();
        $contagem.text('0');
        $salvar.prop('disabled', true);
        $recomecar.prop('disabled', true);
        ocupadoAte = 0;
        abrirCamera();
    }

    function salvar() {
        var campos = aceitas.map(function (foto, indice) {
            return ['fotos[]', foto.imagem, 'foto-' + (indice + 1) + '.jpg'];
        });

        $salvar.prop('disabled', true);
        $recomecar.prop('disabled', true);
        orientar('Salvando as fotos...', 'aguarde');

        Facial.enviar(urlSalvar, campos).done(function (resposta) {
            window.location.assign(resposta.redirecionar);
        }).fail(function (xhr) {
            orientar(Facial.mensagemDoServidor(xhr), 'erro');
            $recomecar.prop('disabled', false);
        });
    }

    $abrir.on('click', abrirCamera);
    $recomecar.on('click', recomecar);
    $salvar.on('click', salvar);
    window.addEventListener('pagehide', parar);

    abrirCamera();
});

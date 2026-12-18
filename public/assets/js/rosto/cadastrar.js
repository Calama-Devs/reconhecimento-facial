/**
 * Cadastro de rosto.
 *
 * Abre a câmera, acha o rosto com o detector do MediaPipe (rodando no próprio navegador, servido
 * pelo sistema) e captura sozinho quando o rosto está centralizado, grande o bastante e de frente.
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

    var config = {
        avaliar: String($pagina.data('urlAvaliar')),
        salvar: String($pagina.data('urlSalvar')),
        fotos: Number($pagina.data('fotos')) || 3,
        detectorJs: String($pagina.data('detectorJs')),
        detectorWasm: String($pagina.data('detectorWasm')),
        detectorModelo: String($pagina.data('detectorModelo'))
    };

    var video = document.getElementById('rosto-video');
    var guia = document.getElementById('rosto-guia');
    var pincel = guia.getContext('2d');
    var $orientacao = $('#rosto-orientacao');
    var $abrir = $('#rosto-abrir');
    var $contagem = $('#rosto-contagem');
    var $fotos = $('#rosto-fotos');
    var $salvar = $('#rosto-salvar');
    var $recomecar = $('#rosto-recomecar');

    var detector = null;
    var fluxo = null;
    var ativo = false;
    var ocupadoAte = 0;
    var aguardandoServidor = false;
    var estaveis = 0;
    var ultimaCaptura = 0;
    var ultimoTempoDoVideo = -1;
    var aceitas = [];

    function orientar(texto, situacao) {
        $orientacao.text(texto).attr('data-situacao', situacao);
    }

    function mensagemDoServidor(xhr) {
        if (xhr.responseJSON && typeof xhr.responseJSON.mensagem === 'string') {
            return xhr.responseJSON.mensagem;
        }

        if (xhr.status === 403 || xhr.status === 401) {
            return 'Sua sessão expirou ou você não tem permissão. Recarregue a página.';
        }

        return 'Não foi possível falar com o servidor. Tente de novo.';
    }

    function mensagemDeErroDaCamera(erro) {
        var nome = erro && erro.name ? erro.name : '';

        if (nome === 'NotAllowedError' || nome === 'SecurityError') {
            return 'O navegador não liberou a câmera. Permita o uso da câmera e tente de novo.';
        }

        if (nome === 'NotFoundError' || nome === 'OverconstrainedError') {
            return 'Nenhuma câmera foi encontrada neste aparelho.';
        }

        if (nome === 'NotReadableError') {
            return 'A câmera está em uso por outro programa. Feche-o e tente de novo.';
        }

        return 'Não foi possível iniciar a câmera ou o detector de rosto. Recarregue a página.';
    }

    function pararCamera() {
        ativo = false;

        if (fluxo !== null) {
            fluxo.getTracks().forEach(function (trilha) {
                trilha.stop();
            });
            fluxo = null;
        }

        video.srcObject = null;
    }

    function carregarDetector() {
        if (detector !== null) {
            return Promise.resolve();
        }

        orientar('Carregando o detector de rosto...', 'aguarde');

        return window.Vision.FaceDetector.createFromOptions(
            { wasmLoaderPath: config.detectorJs, wasmBinaryPath: config.detectorWasm },
            {
                baseOptions: { modelAssetPath: config.detectorModelo, delegate: 'CPU' },
                runningMode: 'VIDEO',
                minDetectionConfidence: 0.6
            }
        ).then(function (criado) {
            detector = criado;
        });
    }

    function abrirCamera() {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            orientar('Este navegador não dá acesso à câmera. Use um navegador atualizado, num endereço https.', 'erro');

            return;
        }

        $abrir.addClass('d-none');
        orientar('Abrindo a câmera...', 'aguarde');

        navigator.mediaDevices.getUserMedia({
            audio: false,
            video: { facingMode: 'user', width: { ideal: 1280 }, height: { ideal: 720 } }
        }).then(function (recebido) {
            fluxo = recebido;
            video.srcObject = recebido;

            return video.play();
        }).then(carregarDetector).then(function () {
            ativo = true;
            estaveis = 0;
            ultimoTempoDoVideo = -1;
            orientar('Posicione o rosto dentro do oval.', 'aguarde');
            window.requestAnimationFrame(acompanhar);
        }).catch(function (erro) {
            window.console.error(erro);
            pararCamera();
            orientar(mensagemDeErroDaCamera(erro), 'erro');
            $abrir.removeClass('d-none');
        });
    }

    function acompanhar() {
        if (!ativo) {
            return;
        }

        if (video.readyState >= 2 && video.currentTime !== ultimoTempoDoVideo) {
            ultimoTempoDoVideo = video.currentTime;
            avaliarQuadro(detector.detectForVideo(video, performance.now()).detections);
        }

        window.requestAnimationFrame(acompanhar);
    }

    function conferirEnquadramento(deteccoes, largura, altura) {
        if (deteccoes.length === 0) {
            return { ok: false, mensagem: 'Posicione o rosto dentro do oval.' };
        }

        if (deteccoes.length > 1) {
            return { ok: false, mensagem: 'Só a pessoa cadastrada deve aparecer na câmera.' };
        }

        var caixa = deteccoes[0].boundingBox;
        var proporcao = caixa.width / largura;
        var centroX = (caixa.originX + caixa.width / 2) / largura - 0.5;
        var centroY = (caixa.originY + caixa.height / 2) / altura - 0.5;

        if (proporcao < REGRAS.tamanhoMinimo) {
            return { ok: false, mensagem: 'Aproxime-se da câmera.' };
        }

        if (proporcao > REGRAS.tamanhoMaximo) {
            return { ok: false, mensagem: 'Afaste-se um pouco da câmera.' };
        }

        if (Math.abs(centroX) > REGRAS.desvioDoCentro || Math.abs(centroY) > REGRAS.desvioDoCentro) {
            return { ok: false, mensagem: 'Centralize o rosto no oval.' };
        }

        // Pontos do BlazeFace: olho direito, olho esquerdo, ponta do nariz, boca e orelhas (0 a 1).
        var pontos = deteccoes[0].keypoints || [];

        if (pontos.length >= 3) {
            var dx = (pontos[1].x - pontos[0].x) * largura;
            var dy = (pontos[1].y - pontos[0].y) * altura;
            var distancia = Math.hypot(dx, dy) || 1;
            var inclinacao = Math.abs(Math.atan2(dy, dx) * 180 / Math.PI);
            var meioDosOlhos = (pontos[0].x + pontos[1].x) / 2 * largura;

            if (inclinacao > 90) {
                inclinacao = 180 - inclinacao;
            }

            if (inclinacao > REGRAS.inclinacaoMaxima) {
                return { ok: false, mensagem: 'Endireite a cabeça.' };
            }

            if (Math.abs(pontos[2].x * largura - meioDosOlhos) / distancia > REGRAS.desvioFrontal) {
                return { ok: false, mensagem: 'Olhe de frente para a câmera.' };
            }
        }

        return { ok: true, caixa: caixa };
    }

    function desenharGuia(largura, altura, enquadrado) {
        if (guia.width !== largura || guia.height !== altura) {
            guia.width = largura;
            guia.height = altura;
        }

        var raioX = Math.min(largura, altura) * 0.3;
        var raioY = raioX * 1.3;

        pincel.clearRect(0, 0, largura, altura);
        pincel.beginPath();
        pincel.rect(0, 0, largura, altura);
        pincel.ellipse(largura / 2, altura / 2, raioX, raioY, 0, 0, 2 * Math.PI);
        pincel.fillStyle = 'rgba(0, 0, 0, 0.45)';
        pincel.fill('evenodd');

        pincel.beginPath();
        pincel.ellipse(largura / 2, altura / 2, raioX, raioY, 0, 0, 2 * Math.PI);
        pincel.lineWidth = Math.max(3, largura / 200);
        pincel.strokeStyle = enquadrado ? '#00d25b' : 'rgba(255, 255, 255, 0.85)';
        pincel.stroke();
    }

    function avaliarQuadro(deteccoes) {
        var largura = video.videoWidth;
        var altura = video.videoHeight;
        var situacao = conferirEnquadramento(deteccoes, largura, altura);

        desenharGuia(largura, altura, situacao.ok);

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
            capturar(situacao.caixa, largura, altura);
        }
    }

    function capturar(caixa, largura, altura) {
        var margemX = caixa.width * REGRAS.margem;
        var margemY = caixa.height * REGRAS.margem;
        var x = Math.max(0, caixa.originX - margemX);
        var y = Math.max(0, caixa.originY - margemY * 1.2);
        var largura2 = Math.min(largura, caixa.originX + caixa.width + margemX) - x;
        var altura2 = Math.min(altura, caixa.originY + caixa.height + margemY) - y;
        var escala = Math.min(1, REGRAS.ladoMaximo / Math.max(largura2, altura2));
        var tela = document.createElement('canvas');

        tela.width = Math.round(largura2 * escala);
        tela.height = Math.round(altura2 * escala);
        tela.getContext('2d').drawImage(video, x, y, largura2, altura2, 0, 0, tela.width, tela.height);

        aguardandoServidor = true;
        ultimaCaptura = performance.now();
        estaveis = 0;
        orientar('Conferindo a foto...', 'aguarde');

        var miniatura = tela.toDataURL('image/jpeg', 0.85);

        tela.toBlob(function (imagem) {
            enviarParaAvaliacao(imagem, miniatura);
        }, 'image/jpeg', 0.92);
    }

    function enviarParaAvaliacao(imagem, miniatura) {
        var dados = new FormData();

        dados.append('foto', imagem, 'foto.jpg');

        $.ajax({
            url: config.avaliar,
            method: 'POST',
            data: dados,
            processData: false,
            contentType: false,
            dataType: 'json'
        }).done(function (resposta) {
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

            if (aceitas.length >= config.fotos) {
                concluirCaptura();

                return;
            }

            ocupadoAte = performance.now() + REGRAS.intervaloEntreFotos;
            orientar('Foto ' + aceitas.length + ' aceita. Continue olhando para a câmera.', 'bom');
        }).fail(function (xhr) {
            pararCamera();
            orientar(mensagemDoServidor(xhr), 'erro');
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
        // Congela o último quadro no lugar do vídeo, que fica preto quando a câmera é desligada.
        pincel.drawImage(video, 0, 0, guia.width, guia.height);
        pararCamera();
        orientar('Pronto. Confira as fotos capturadas e clique em Salvar fotos.', 'bom');
        $salvar.prop('disabled', false);
        $recomecar.prop('disabled', false);
    }

    function recomecar() {
        pararCamera();
        pincel.clearRect(0, 0, guia.width, guia.height);
        aceitas = [];
        $fotos.empty();
        $contagem.text('0');
        $salvar.prop('disabled', true);
        $recomecar.prop('disabled', true);
        ocupadoAte = 0;
        abrirCamera();
    }

    function salvar() {
        var dados = new FormData();

        aceitas.forEach(function (foto, indice) {
            dados.append('fotos[]', foto.imagem, 'foto-' + (indice + 1) + '.jpg');
        });

        $salvar.prop('disabled', true);
        $recomecar.prop('disabled', true);
        orientar('Salvando as fotos...', 'aguarde');

        $.ajax({
            url: config.salvar,
            method: 'POST',
            data: dados,
            processData: false,
            contentType: false,
            dataType: 'json'
        }).done(function (resposta) {
            window.location.assign(resposta.redirecionar);
        }).fail(function (xhr) {
            orientar(mensagemDoServidor(xhr), 'erro');
            $recomecar.prop('disabled', false);
        });
    }

    $abrir.on('click', abrirCamera);
    $recomecar.on('click', recomecar);
    $salvar.on('click', salvar);
    window.addEventListener('pagehide', pararCamera);

    abrirCamera();
});

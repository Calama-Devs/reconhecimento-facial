/**
 * Câmera e detector de rosto das telas de rosto (cadastro e "Quem sou eu?").
 *
 * O detector é o FaceDetector do MediaPipe, rodando no próprio navegador com os arquivos servidos
 * pelo sistema (vendor/mediapipe). Exige window.Vision (vision_bundle.js) carregado antes.
 */
window.CameraFacial = (function () {
    'use strict';

    /**
     * @param {{video: HTMLVideoElement, guia: HTMLCanvasElement, detectorJs: string, detectorWasm: string,
     *          detectorModelo: string}} opcoes
     */
    function Camera(opcoes) {
        this.video = opcoes.video;
        this.guia = opcoes.guia;
        this.pincel = opcoes.guia.getContext('2d');
        this.arquivos = opcoes;
        this.detector = null;
        this.fluxo = null;
        this.ultimoTempo = -1;
    }

    Camera.prototype.carregarDetector = function () {
        var camera = this;

        if (camera.detector !== null) {
            return Promise.resolve();
        }

        return window.Vision.FaceDetector.createFromOptions(
            { wasmLoaderPath: camera.arquivos.detectorJs, wasmBinaryPath: camera.arquivos.detectorWasm },
            {
                baseOptions: { modelAssetPath: camera.arquivos.detectorModelo, delegate: 'CPU' },
                runningMode: 'VIDEO',
                minDetectionConfidence: 0.6
            }
        ).then(function (criado) {
            camera.detector = criado;
        });
    };

    /**
     * Abre a câmera frontal e carrega o detector. A promessa falha com o erro do navegador.
     */
    Camera.prototype.abrir = function () {
        var camera = this;

        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            return Promise.reject(new Error('SemCamera'));
        }

        return navigator.mediaDevices.getUserMedia({
            audio: false,
            video: { facingMode: 'user', width: { ideal: 1280 }, height: { ideal: 720 } }
        }).then(function (fluxo) {
            camera.fluxo = fluxo;
            camera.video.srcObject = fluxo;
            camera.ultimoTempo = -1;

            return camera.video.play();
        }).then(function () {
            return camera.carregarDetector();
        });
    };

    Camera.prototype.parar = function () {
        if (this.fluxo !== null) {
            this.fluxo.getTracks().forEach(function (trilha) {
                trilha.stop();
            });
            this.fluxo = null;
        }

        this.video.srcObject = null;
    };

    Camera.prototype.ligada = function () {
        return this.fluxo !== null;
    };

    /**
     * Rostos do quadro atual do vídeo, ou null se ainda não chegou quadro novo.
     */
    Camera.prototype.detectar = function () {
        if (this.detector === null || this.video.readyState < 2 || this.video.currentTime === this.ultimoTempo) {
            return null;
        }

        this.ultimoTempo = this.video.currentTime;

        return this.detector.detectForVideo(this.video, performance.now()).detections;
    };

    Camera.prototype.largura = function () {
        return this.video.videoWidth;
    };

    Camera.prototype.altura = function () {
        return this.video.videoHeight;
    };

    /**
     * Escurece tudo fora do oval e pinta o contorno de verde quando o rosto está bem enquadrado.
     */
    Camera.prototype.desenharGuia = function (enquadrado) {
        var largura = this.largura();
        var altura = this.altura();
        var pincel = this.pincel;

        if (this.guia.width !== largura || this.guia.height !== altura) {
            this.guia.width = largura;
            this.guia.height = altura;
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
    };

    /**
     * Deixa o último quadro no lugar do vídeo, que fica preto quando a câmera é desligada.
     */
    Camera.prototype.congelar = function () {
        this.pincel.drawImage(this.video, 0, 0, this.guia.width, this.guia.height);
    };

    Camera.prototype.limparGuia = function () {
        this.pincel.clearRect(0, 0, this.guia.width, this.guia.height);
    };

    /**
     * Recorte do rosto com margem em volta, reduzido ao lado máximo. Devolve um canvas.
     */
    Camera.prototype.recortar = function (caixa, margem, ladoMaximo) {
        var largura = this.largura();
        var altura = this.altura();
        var margemX = caixa.width * margem;
        var margemY = caixa.height * margem;
        var x = Math.max(0, caixa.originX - margemX);
        var y = Math.max(0, caixa.originY - margemY * 1.2);
        var larguraDoRecorte = Math.min(largura, caixa.originX + caixa.width + margemX) - x;
        var alturaDoRecorte = Math.min(altura, caixa.originY + caixa.height + margemY) - y;
        var escala = Math.min(1, ladoMaximo / Math.max(larguraDoRecorte, alturaDoRecorte));
        var tela = document.createElement('canvas');

        tela.width = Math.round(larguraDoRecorte * escala);
        tela.height = Math.round(alturaDoRecorte * escala);
        tela.getContext('2d').drawImage(
            this.video, x, y, larguraDoRecorte, alturaDoRecorte, 0, 0, tela.width, tela.height
        );

        return tela;
    };

    /**
     * JPEG de um canvas, na hora. O toBlob do Chrome espera a página ficar ociosa, o que nunca
     * acontece com o detector rodando: ele só comprimia depois de 1 s.
     */
    function paraJpeg(tela, qualidade) {
        var url = tela.toDataURL('image/jpeg', qualidade);
        var binario = window.atob(url.slice(url.indexOf(',') + 1));
        var bytes = new Uint8Array(binario.length);

        for (var i = 0; i < binario.length; i++) {
            bytes[i] = binario.charCodeAt(i);
        }

        return new Blob([bytes], { type: 'image/jpeg' });
    }

    /**
     * Confere um quadro: um rosto só, do tamanho certo, no centro e de frente.
     *
     * @return {{ok: boolean, mensagem: string, caixa: (Object|undefined)}}
     */
    function conferirEnquadramento(deteccoes, largura, altura, regras) {
        if (deteccoes.length === 0) {
            return { ok: false, mensagem: 'Posicione o rosto dentro do oval.' };
        }

        if (deteccoes.length > 1) {
            return { ok: false, mensagem: 'Só uma pessoa deve aparecer na câmera.' };
        }

        var caixa = deteccoes[0].boundingBox;
        var proporcao = caixa.width / largura;
        var centroX = (caixa.originX + caixa.width / 2) / largura - 0.5;
        var centroY = (caixa.originY + caixa.height / 2) / altura - 0.5;

        if (proporcao < regras.tamanhoMinimo) {
            return { ok: false, mensagem: 'Aproxime-se da câmera.' };
        }

        if (proporcao > regras.tamanhoMaximo) {
            return { ok: false, mensagem: 'Afaste-se um pouco da câmera.' };
        }

        if (Math.abs(centroX) > regras.desvioDoCentro || Math.abs(centroY) > regras.desvioDoCentro) {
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

            if (inclinacao > regras.inclinacaoMaxima) {
                return { ok: false, mensagem: 'Endireite a cabeça.' };
            }

            if (Math.abs(pontos[2].x * largura - meioDosOlhos) / distancia > regras.desvioFrontal) {
                return { ok: false, mensagem: 'Olhe de frente para a câmera.' };
            }
        }

        return { ok: true, mensagem: '', caixa: caixa };
    }

    function mensagemDeErro(erro) {
        var nome = erro && erro.name ? erro.name : '';

        if (erro && erro.message === 'SemCamera') {
            return 'Este navegador não dá acesso à câmera. Use um navegador atualizado, num endereço https.';
        }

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

    function mensagemDoServidor(xhr) {
        if (xhr.responseJSON && typeof xhr.responseJSON.mensagem === 'string') {
            return xhr.responseJSON.mensagem;
        }

        if (xhr.status === 403 || xhr.status === 401) {
            return 'Sua sessão expirou ou você não tem permissão. Recarregue a página.';
        }

        return 'Não foi possível falar com o servidor. Tente de novo.';
    }

    /**
     * Envia arquivos por POST (multipart) e devolve a promessa do jQuery com a resposta JSON.
     *
     * @param {Array<Array>} campos [nome, Blob, nomeDoArquivo] ou [nome, texto]
     */
    function enviar(url, campos) {
        var dados = new FormData();

        campos.forEach(function (campo) {
            if (campo.length === 3) {
                dados.append(campo[0], campo[1], campo[2]);
            } else {
                dados.append(campo[0], campo[1]);
            }
        });

        return $.ajax({
            url: url,
            method: 'POST',
            data: dados,
            processData: false,
            contentType: false,
            dataType: 'json'
        });
    }

    return {
        Camera: Camera,
        conferirEnquadramento: conferirEnquadramento,
        paraJpeg: paraJpeg,
        mensagemDeErro: mensagemDeErro,
        mensagemDoServidor: mensagemDoServidor,
        enviar: enviar
    };
})();

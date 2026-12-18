<?php

declare(strict_types=1);

namespace App\Libraries;

use Config\Fotos;
use GdImage;
use LogicException;
use RuntimeException;

/**
 * Guarda as fotos de rosto criptografadas em disco.
 *
 * Toda imagem recebida é conferida pelo conteúdo (não pelo nome nem pelo tipo informado),
 * limitada em tamanho e dimensões e regravada como JPEG, o que descarta metadados (EXIF,
 * localização, modelo do aparelho). O arquivo leva XChaCha20-Poly1305 com o nome do arquivo
 * como dado associado: trocar um arquivo pelo de outra pessoa faz a leitura falhar.
 *
 * Formato do arquivo: "RFF1" + nonce (24 bytes) + texto cifrado.
 */
final class CofreFotos
{
    private const CABECALHO = 'RFF1';
    private const EXTENSAO  = '.foto';
    private const NOME      = '/\A[0-9a-f]{32}\.foto\z/';

    public function __construct(private readonly Fotos $configuracao)
    {
    }

    /**
     * Confere a imagem recebida e a regrava como JPEG limpo.
     *
     * @return array{imagem: string, largura: int, altura: int, hash: string}
     *
     * @throws FotoRecusada
     */
    public function prepararImagem(string $conteudo): array
    {
        [$largura, $altura] = $this->conferirConteudo($conteudo);

        $original = @imagecreatefromstring($conteudo);

        if (! $original instanceof GdImage) {
            throw new FotoRecusada('FOTO_ILEGIVEL', 'Não foi possível ler a imagem. Tente de novo.');
        }

        $escala = min(1, $this->configuracao->ladoGravado / max($largura, $altura));
        $novaLargura = max(1, (int) round($largura * $escala));
        $novaAltura  = max(1, (int) round($altura * $escala));

        // Tela nova com fundo branco: reduz, achata a transparência do PNG e não leva nada do original.
        $tela = imagecreatetruecolor($novaLargura, $novaAltura);
        imagefill($tela, 0, 0, (int) imagecolorallocate($tela, 255, 255, 255));
        imagecopyresampled($tela, $original, 0, 0, 0, 0, $novaLargura, $novaAltura, $largura, $altura);

        ob_start();
        imagejpeg($tela, null, $this->configuracao->qualidadeJpeg);
        $jpeg = (string) ob_get_clean();

        return ['imagem' => $jpeg, 'largura' => $novaLargura, 'altura' => $novaAltura, 'hash' => hash('sha256', $jpeg)];
    }

    /**
     * Criptografa e grava a imagem. Devolve o nome do arquivo, que vai para fotos_faciais.arquivo.
     */
    public function guardar(string $imagem): string
    {
        $arquivo = bin2hex(random_bytes(16)) . self::EXTENSAO;
        $nonce   = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $cifrado = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($imagem, $arquivo, $nonce, $this->chave());

        $pasta = $this->pasta();
        $parcial = $pasta . $arquivo . '.parcial';

        if (file_put_contents($parcial, self::CABECALHO . $nonce . $cifrado, LOCK_EX) === false) {
            throw new RuntimeException('Não foi possível gravar a foto em disco.');
        }

        chmod($parcial, 0640);

        if (! rename($parcial, $pasta . $arquivo)) {
            @unlink($parcial);

            throw new RuntimeException('Não foi possível gravar a foto em disco.');
        }

        return $arquivo;
    }

    /**
     * Imagem original de uma foto gravada.
     *
     * @throws RuntimeException Se o arquivo não existir, estiver adulterado ou a chave não for a mesma.
     */
    public function ler(string $arquivo): string
    {
        $caminho  = $this->caminho($arquivo);
        $conteudo = is_file($caminho) ? file_get_contents($caminho) : false;
        $inicio   = strlen(self::CABECALHO) + SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;

        if (! is_string($conteudo) || ! str_starts_with($conteudo, self::CABECALHO) || strlen($conteudo) <= $inicio) {
            throw new RuntimeException('Arquivo de foto ausente ou em formato desconhecido.');
        }

        $nonce  = substr($conteudo, strlen(self::CABECALHO), SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $imagem = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(
            substr($conteudo, $inicio),
            $arquivo,
            $nonce,
            $this->chave(),
        );

        if ($imagem === false) {
            throw new RuntimeException('Foto adulterada ou gravada com outra chave.');
        }

        return $imagem;
    }

    /**
     * Apaga o arquivo da foto. Devolve true também quando ele já não existia.
     */
    public function apagar(string $arquivo): bool
    {
        $caminho = $this->caminho($arquivo);

        return ! is_file($caminho) || unlink($caminho);
    }

    /**
     * @return array{0: int, 1: int} Largura e altura informadas no cabeçalho da imagem.
     *
     * @throws FotoRecusada
     */
    private function conferirConteudo(string $conteudo): array
    {
        if ($conteudo === '') {
            throw new FotoRecusada('FOTO_AUSENTE', 'Nenhuma imagem foi enviada.');
        }

        if (strlen($conteudo) > $this->configuracao->tamanhoMaximo) {
            throw new FotoRecusada('FOTO_PESADA_DEMAIS', 'A imagem passa do tamanho permitido.');
        }

        $dados = @getimagesizefromstring($conteudo);
        $tipo  = (new \finfo(FILEINFO_MIME_TYPE))->buffer($conteudo);

        if (
            $dados === false
            || ! in_array($dados[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)
            || ! in_array($tipo, ['image/jpeg', 'image/png'], true)
        ) {
            throw new FotoRecusada('FORMATO_INVALIDO', 'Envie uma imagem JPEG ou PNG.');
        }

        [$largura, $altura] = $dados;

        if (min($largura, $altura) < $this->configuracao->ladoMinimo) {
            throw new FotoRecusada('FOTO_PEQUENA_DEMAIS', 'A imagem é pequena demais para um cadastro de rosto.');
        }

        if (max($largura, $altura) > $this->configuracao->ladoMaximo) {
            throw new FotoRecusada('FOTO_GRANDE_DEMAIS', 'A imagem tem dimensões grandes demais.');
        }

        return [$largura, $altura];
    }

    private function caminho(string $arquivo): string
    {
        if (preg_match(self::NOME, $arquivo) !== 1) {
            throw new RuntimeException('Nome de arquivo de foto inválido.');
        }

        return $this->pasta() . $arquivo;
    }

    private function pasta(): string
    {
        $pasta = rtrim($this->configuracao->pasta, '/\\') . DIRECTORY_SEPARATOR;

        if (! is_dir($pasta) && ! mkdir($pasta, 0750, true) && ! is_dir($pasta)) {
            throw new RuntimeException('Não foi possível criar a pasta das fotos.');
        }

        return $pasta;
    }

    private function chave(): string
    {
        $chave = $this->configuracao->chave;

        if (preg_match('/\A[0-9a-f]{64}\z/i', $chave) !== 1) {
            throw new LogicException('FOTOS_CHAVE ausente ou inválida no .env (64 caracteres hexadecimais).');
        }

        return (string) hex2bin($chave);
    }
}

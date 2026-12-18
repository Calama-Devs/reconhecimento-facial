<?php

declare(strict_types=1);

namespace App\Controllers;

use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Respostas JSON das telas de rosto e leitura das imagens enviadas por elas.
 *
 * @property ResponseInterface $response
 */
trait RespostaJson
{
    /**
     * Resposta com o status do tipo de resultado e o token CSRF novo (ele muda a cada envio).
     *
     * @param array<string, mixed> $resultado
     */
    private function responderJson(array $resultado): ResponseInterface
    {
        $status = [
            'sucesso'       => 200,
            'validacao'     => 422,
            'regra_negocio' => 422,
            'permissao'     => 403,
            'inesperado'    => 503,
        ];

        return $this->response
            ->setStatusCode($status[$resultado['tipo']] ?? 500)
            ->setHeader('X-CSRF-TOKEN', csrf_hash())
            ->setHeader('Cache-Control', 'no-store')
            ->setJSON($resultado);
    }

    private function lerArquivo(?UploadedFile $arquivo): ?string
    {
        if ($arquivo === null || ! $arquivo->isValid() || $arquivo->hasMoved()) {
            return null;
        }

        $conteudo = file_get_contents($arquivo->getTempName());

        return is_string($conteudo) && $conteudo !== '' ? $conteudo : null;
    }

    /**
     * @return array{sucesso: bool, tipo: string, codigo: string, mensagem: string}
     */
    private function recusa(string $codigo, string $mensagem): array
    {
        return ['sucesso' => false, 'tipo' => 'validacao', 'codigo' => $codigo, 'mensagem' => $mensagem];
    }
}

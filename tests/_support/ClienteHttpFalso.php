<?php

declare(strict_types=1);

namespace Tests\Support;

use CodeIgniter\HTTP\Exceptions\HTTPException;
use CodeIgniter\Test\Mock\MockCURLRequest;

/**
 * Cliente HTTP que devolve uma resposta pronta ou simula o serviço fora do ar.
 */
final class ClienteHttpFalso extends MockCURLRequest
{
    private bool $falhar = false;

    /**
     * @param array<string, mixed> $corpo
     */
    public function responder(int $status, array $corpo): void
    {
        $this->setOutput("HTTP/1.1 {$status} X\r\nContent-Type: application/json\r\n\r\n" . json_encode($corpo));
    }

    public function falhar(): void
    {
        $this->falhar = true;
    }

    protected function sendRequest(array $curlOptions = []): string
    {
        if ($this->falhar) {
            throw HTTPException::forCurlError('7', 'Failed to connect');
        }

        return parent::sendRequest($curlOptions);
    }
}

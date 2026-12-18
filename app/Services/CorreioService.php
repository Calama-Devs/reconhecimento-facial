<?php

declare(strict_types=1);

namespace App\Services;

use CodeIgniter\Email\Email;
use Config\Email as ConfiguracaoEmail;
use Throwable;

/**
 * Envio dos e-mails do sistema, em texto simples.
 *
 * Falhas vão para o log sem o endereço do destinatário. Em desenvolvimento, sem servidor SMTP
 * configurado, a mensagem é escrita no log em vez de enviada, para testar os fluxos no Laragon.
 */
final class CorreioService
{
    public function __construct(
        private readonly Email $email,
        private readonly ConfiguracaoEmail $configuracao,
    ) {
    }

    /**
     * @param array<string, mixed> $dados Dados da view da mensagem.
     */
    public function enviar(string $para, string $assunto, string $view, array $dados = []): bool
    {
        $mensagem = view($view, $dados, ['debug' => false]);

        if (ENVIRONMENT === 'development' && $this->configuracao->SMTPHost === '') {
            log_message('info', "E-mail não enviado (sem SMTP em desenvolvimento).\nAssunto: {assunto}\n{mensagem}", [
                'assunto'  => $assunto,
                'mensagem' => $mensagem,
            ]);

            return true;
        }

        try {
            $this->email->clear();
            $this->email->setFrom($this->configuracao->fromEmail, $this->configuracao->fromName);
            $this->email->setTo($para);
            $this->email->setSubject($assunto);
            $this->email->setMessage($mensagem);

            if ($this->email->send(false)) {
                return true;
            }

            log_message('error', 'Falha ao enviar o e-mail "{assunto}".', ['assunto' => $assunto]);
        } catch (Throwable $erro) {
            log_message('error', 'Falha ao enviar o e-mail "{assunto}": {classe}.', [
                'assunto' => $assunto,
                'classe'  => $erro::class,
            ]);
        }

        return false;
    }
}

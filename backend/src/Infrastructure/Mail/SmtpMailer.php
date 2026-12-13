<?php

declare(strict_types=1);

namespace App\Infrastructure\Mail;

use PHPMailer\PHPMailer\PHPMailer;
use Throwable;

/**
 * Implementación de MailerInterface mediante SMTP y PHPMailer.
 */
final class SmtpMailer implements MailerInterface
{
    public function __construct(private MailConfig $config)
    {
    }

    public function send(MailMessage $message): bool
    {
        if (!$this->config->isValidForSmtp()) {
            error_log('[SmtpMailer] Configuración SMTP desactivada o incompleta.');
            return false;
        }
        if (!class_exists(PHPMailer::class)) {
            error_log('[SmtpMailer] PHPMailer no está instalado; ejecuta composer install.');
            return false;
        }

        try {
            $m = new PHPMailer(true);
            $m->isSMTP();
            $m->Host       = $this->config->host;
            $m->SMTPAuth   = true;
            $m->Username   = $this->config->username;
            $m->Password   = $this->config->password;
            $m->SMTPSecure = $this->config->encryption === 'ssl'
                ? PHPMailer::ENCRYPTION_SMTPS
                : PHPMailer::ENCRYPTION_STARTTLS;
            $m->Port    = $this->config->port;
            $m->Timeout = 10;
            $m->CharSet = 'UTF-8';

            $senderName = $message->fromName !== '' ? $message->fromName : $this->config->fromName;
            $m->setFrom($this->config->fromAddress, $senderName);
            $m->addAddress($message->toEmail, $message->toName);
            $m->isHTML(true);
            $m->Subject = $message->subject;
            $m->Body    = $message->htmlBody;
            $m->AltBody = $message->textBody;

            return $m->send();
        } catch (Throwable $e) {
            error_log('[SmtpMailer] Error SMTP: ' . $e->getMessage());
            return false;
        }
    }
}

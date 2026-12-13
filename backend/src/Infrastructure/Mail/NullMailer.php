<?php

declare(strict_types=1);

namespace App\Infrastructure\Mail;

/**
 * Implementación nula de MailerInterface (descarta envíos sin usar SMTP).
 */
final class NullMailer implements MailerInterface
{
    public function __construct(private bool $returnValue = true)
    {
    }

    public function send(MailMessage $message): bool
    {
        return $this->returnValue;
    }
}

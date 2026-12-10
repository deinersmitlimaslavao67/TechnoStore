<?php

declare(strict_types=1);

namespace App\Infrastructure\Mail;

/**
 * Contrato de transporte de correo electrónico en infraestructura.
 */
interface MailerInterface
{
    public function send(MailMessage $message): bool;
}

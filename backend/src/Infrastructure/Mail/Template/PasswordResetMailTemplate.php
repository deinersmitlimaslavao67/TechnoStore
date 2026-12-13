<?php

declare(strict_types=1);

namespace App\Infrastructure\Mail\Template;

use App\Infrastructure\Mail\MailMessage;

/**
 * Plantilla de correo para restablecimiento de contraseña.
 */
final class PasswordResetMailTemplate
{
    public function render(PasswordResetMailDto $dto): MailMessage
    {
        $html = '<div style="font-family:Arial,sans-serif;max-width:560px;margin:auto;padding:24px;color:#172033">'
            . '<h2>Restablece tu contraseña</h2><p>Hola ' . $this->h($dto->customerName) . ',</p>'
            . '<p>Recibimos una solicitud para cambiar la contraseña de tu cuenta.</p>'
            . '<p><a href="' . $this->h($dto->resetUrl) . '" style="display:inline-block;padding:12px 18px;background:#1f4e79;color:#fff;text-decoration:none;border-radius:6px">Crear nueva contraseña</a></p>'
            . '<p>El enlace vence en una hora y solo puede utilizarse una vez. Si no solicitaste este cambio, ignora este correo.</p>'
            . '</div>';

        return new MailMessage(
            toEmail: $dto->email,
            toName: $dto->customerName,
            subject: 'Restablece tu contraseña de ' . $dto->appName,
            htmlBody: $html,
            textBody: "Hola {$dto->customerName}. Restablece tu contraseña en {$dto->resetUrl}. El enlace vence en una hora.",
            fromName: $dto->appName
        );
    }

    private function h(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

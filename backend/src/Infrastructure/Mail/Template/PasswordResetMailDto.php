<?php

declare(strict_types=1);

namespace App\Infrastructure\Mail\Template;

/**
 * DTO con los datos necesarios para renderizar el correo de restablecimiento de contraseña.
 */
final class PasswordResetMailDto
{
    public function __construct(
        public readonly string $email,
        public readonly string $customerName,
        public readonly string $resetUrl,
        public readonly string $appName = 'TechnoStore'
    ) {
    }
}

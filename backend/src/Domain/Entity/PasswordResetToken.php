<?php

declare(strict_types=1);

namespace App\Domain\Entity;

/**
 * DTO/Entidad para tokens de recuperación y restablecimiento de contraseña.
 */
final class PasswordResetToken
{
    public function __construct(
        public readonly int $userId,
        public readonly string $tokenHash
    ) {
    }
}

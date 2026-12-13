<?php

declare(strict_types=1);

namespace App\Services\Contract;

/**
 * Contrato para hashing y verificación de contraseñas.
 */
interface PasswordHasherInterface
{
    public function hash(string $password): string;

    public function verify(string $password, string $hash): bool;
}

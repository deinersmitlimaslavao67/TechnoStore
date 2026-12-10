<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Contrato para limitadores de frecuencia con almacenamiento intercambiable (archivo, BD, Redis o nulo).
 */
interface RateLimiterInterface
{
    public function hit(
        string $scope,
        string $ip,
        string $email,
        int $maxAttempts = 5,
        int $windowSeconds = 300
    ): void;

    public function clear(string $scope, string $ip, string $email): void;
}

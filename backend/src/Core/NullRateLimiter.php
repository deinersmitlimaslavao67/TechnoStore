<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Implementación nula de RateLimiterInterface para pruebas unitarias sin acceso a disco.
 */
final class NullRateLimiter implements RateLimiterInterface
{
    public function hit(
        string $scope,
        string $ip,
        string $email,
        int $maxAttempts = 5,
        int $windowSeconds = 300
    ): void {
    }

    public function clear(string $scope, string $ip, string $email): void
    {
    }
}

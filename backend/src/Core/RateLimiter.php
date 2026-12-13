<?php

declare(strict_types=1);

namespace App\Core;

use App\Domain\Exception\DomainException;

/**
 * Limitador de frecuencia por IP y correo para proteger login y recuperación.
 */
final class RateLimiter implements RateLimiterInterface
{
    private string $storageDir;

    public function __construct(?string $storageDir = null)
    {
        $this->storageDir = $storageDir ?? (sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'technostore_ratelimit');
    }

    public function hit(
        string $scope,
        string $ip,
        string $email,
        int $maxAttempts = 5,
        int $windowSeconds = 300
    ): void {
        $now = time();
        $keys = $this->bucketKeys($scope, $ip, $email);

        foreach ($keys as $key) {
            $timestamps = $this->readBucket($key, $now, $windowSeconds);
            if (count($timestamps) >= $maxAttempts) {
                throw new DomainException(
                    'Demasiados intentos. Intenta nuevamente en unos minutos.',
                    429
                );
            }
        }

        foreach ($keys as $key) {
            $timestamps = $this->readBucket($key, $now, $windowSeconds);
            $timestamps[] = $now;
            $this->writeBucket($key, $timestamps);
        }
    }

    public function clear(string $scope, string $ip, string $email): void
    {
        foreach ($this->bucketKeys($scope, $ip, $email) as $key) {
            $path = $this->bucketPath($key);
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    /**
     * @return string[]
     */
    private function bucketKeys(string $scope, string $ip, string $email): array
    {
        $keys = ['ip_' . hash('sha256', $scope . '|' . trim($ip))];
        $normalizedEmail = strtolower(trim($email));
        if ($normalizedEmail !== '') {
            $keys[] = 'mail_' . hash('sha256', $scope . '|' . $normalizedEmail);
        }
        return $keys;
    }

    /**
     * @return int[]
     */
    private function readBucket(string $key, int $now, int $windowSeconds): array
    {
        $path = $this->bucketPath($key);
        if (!is_file($path)) {
            return [];
        }

        $raw = @file_get_contents($path);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($data)) {
            return [];
        }

        $cutoff = $now - $windowSeconds;
        return array_values(array_filter(
            $data,
            static fn(mixed $ts): bool => is_int($ts) && $ts > $cutoff
        ));
    }

    /**
     * @param int[] $timestamps
     */
    private function writeBucket(string $key, array $timestamps): void
    {
        if (!is_dir($this->storageDir)) {
            @mkdir($this->storageDir, 0755, true);
        }
        @file_put_contents(
            $this->bucketPath($key),
            json_encode($timestamps),
            LOCK_EX
        );
    }

    private function bucketPath(string $key): string
    {
        return $this->storageDir . DIRECTORY_SEPARATOR . $key . '.json';
    }
}

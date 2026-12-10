<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Contexto inmutable del cliente HTTP actual (IP y esquema), inyectable en servicios.
 */
final class ClientContext
{
    public function __construct(
        public readonly string $ip = '0.0.0.0',
        public readonly bool $isHttps = false
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        $isHttps = !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';

        return new self(
            ip: $request->ip(),
            isHttps: $isHttps
        );
    }

    public function ip(): string
    {
        return $this->ip;
    }
}

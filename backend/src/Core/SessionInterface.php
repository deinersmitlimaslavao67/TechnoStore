<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Abstracción de manejo de sesión para desacoplar servicios y middlewares de $_SESSION.
 */
interface SessionInterface
{
    public function getUser(): ?array;

    public function setUser(array $user): void;

    public function updateUser(array $fields): void;

    public function clear(): void;

    public function regenerate(): void;

    public function get(string $key, mixed $default = null): mixed;

    public function set(string $key, mixed $value): void;
}

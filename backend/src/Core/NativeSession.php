<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Implementación de sesión nativa respaldada por Request.
 */
final class NativeSession implements SessionInterface
{
    public function getUser(): ?array
    {
        return Request::current()->user();
    }

    public function setUser(array $user): void
    {
        Request::current()->setUser($user);
    }

    public function updateUser(array $fields): void
    {
        Request::current()->updateUser($fields);
    }

    public function clear(): void
    {
        Request::current()->clearSession();
    }

    public function regenerate(): void
    {
        Request::current()->regenerateSession();
    }
}

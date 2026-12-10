<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Implementación de sesión nativa con configuración segura de cookies (HttpOnly, SameSite=Lax, Secure).
 */
final class NativeSession implements SessionInterface
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $isHttps = !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';
        ini_set('session.use_strict_mode', '1');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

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

    public function get(string $key, mixed $default = null): mixed
    {
        return Request::current()->sessionGet($key, $default);
    }

    public function set(string $key, mixed $value): void
    {
        Request::current()->sessionSet($key, $value);
    }
}

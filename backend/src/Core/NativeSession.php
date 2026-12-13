<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Implementación de sesión nativa con configuración segura de cookies (HttpOnly, SameSite=Lax, Secure).
 * Encapsula directamente $_SESSION sin depender de estado global oculto en Request::current().
 */
final class NativeSession implements SessionInterface
{
    public static function start(bool $isHttps = false): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        if (!$isHttps) {
            $isHttps = !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';
        }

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
        $user = $_SESSION['usuario'] ?? null;

        return is_array($user) ? $user : null;
    }

    public function setUser(array $user): void
    {
        $this->regenerate();
        unset($user['contrasena_hash']);
        $_SESSION['usuario'] = $user;
    }

    public function updateUser(array $fields): void
    {
        $current = $this->getUser();
        if ($current === null) {
            return;
        }
        unset($fields['contrasena_hash']);
        $_SESSION['usuario'] = array_merge($current, $fields);
    }

    public function clear(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                (string) session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    public function regenerate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }
}

<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Encapsula la petición HTTP entrante: query, body, archivos, método y usuario en sesión.
 */
final class Request
{
    private static ?self $current = null;

    private string $method;
    private array $query;
    private array $body;
    private array $files;
    private array $jsonBody;
    private array $headers;

    public function __construct(
        string $method = 'GET',
        array $query = [],
        array $body = [],
        array $files = [],
        array $jsonBody = [],
        array $headers = []
    ) {
        $this->method   = strtoupper($method ?: 'GET');
        $this->query    = $query;
        $this->body     = $body;
        $this->files    = $files;
        $this->jsonBody = $jsonBody;
        $this->headers  = array_change_key_case($headers, CASE_LOWER);
    }

    public static function fromGlobals(): self
    {
        $raw = @file_get_contents('php://input');
        $decoded = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        $jsonBody = is_array($decoded) ? $decoded : [];

        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $name = str_replace('_', '-', strtolower(substr($key, 5)));
                $headers[$name] = (string) $value;
            }
        }

        $instance = new self(
            (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            $_GET,
            $_POST,
            $_FILES,
            $jsonBody,
            $headers
        );
        self::$current = $instance;
        return $instance;
    }

    public static function current(): self
    {
        if (self::$current === null) {
            return self::fromGlobals();
        }
        return self::$current;
    }

    public static function setCurrent(?self $request): void
    {
        self::$current = $request;
    }

    public function method(): string
    {
        return $this->method;
    }

    public function action(): string
    {
        $val = $this->body['action'] ?? $this->query['action'] ?? '';
        return trim((string) $val);
    }

    public function header(string $name, ?string $default = null): ?string
    {
        return $this->headers[strtolower($name)] ?? $default;
    }

    public function ip(): string
    {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
    }

    public function query(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return $this->query;
        }
        return $this->query[$key] ?? $default;
    }

    public function body(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return $this->body;
        }
        return $this->body[$key] ?? $default;
    }

    public function json(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return $this->jsonBody;
        }
        return $this->jsonBody[$key] ?? $default;
    }

    public function all(): array
    {
        return $this->body + $this->query;
    }

    public function input(string $key, mixed $default = ''): string
    {
        $all = $this->all();
        return isset($all[$key]) ? trim((string) $all[$key]) : (string) $default;
    }

    public function file(string $key): ?array
    {
        $f = $this->files[$key] ?? null;
        return is_array($f) ? $f : null;
    }

    public function files(): array
    {
        return $this->files;
    }

    public function user(): ?array
    {
        $user = $_SESSION['user'] ?? null;
        return is_array($user) ? $user : null;
    }

    public function setUser(array $user): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION['user'] = $user;
    }

    public function updateUser(array $fields): void
    {
        if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) {
            return;
        }
        foreach ($fields as $key => $value) {
            $_SESSION['user'][$key] = $value;
        }
    }

    public function clearSession(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    public function regenerateSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    public function sessionGet(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public function sessionSet(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }
}

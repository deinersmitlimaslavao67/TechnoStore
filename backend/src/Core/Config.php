<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Objeto inmutable de configuración de la aplicación cargado desde variables de entorno.
 */
final class Config
{
    public function __construct(
        public readonly string $dbHost,
        public readonly int $dbPort,
        public readonly string $dbName,
        public readonly string $dbUser,
        public readonly string $dbPass,
        public readonly bool $mailEnabled,
        public readonly string $mailHost,
        public readonly int $mailPort,
        public readonly string $mailEncryption,
        public readonly string $mailUser,
        public readonly string $mailPass,
        public readonly string $mailFrom,
        public readonly string $mailFromName,
        public readonly string $appUrl
    ) {
    }

    public static function fromEnv(?array $server = null): self
    {
        $server ??= $_SERVER;

        $host = self::env('DB_HOST', '127.0.0.1');
        $port = (int) self::env('DB_PORT', '3306');
        if (preg_match('/^(.+):([0-9]+)$/', $host, $matches)) {
            $host = $matches[1];
            $port = (int) $matches[2];
        }

        $mailUser = self::env('MAIL_USER');
        $appUrl = trim(self::env('APP_URL'));
        if ($appUrl === '') {
            $appUrl = self::detectAppUrl($server);
        }

        return new self(
            dbHost: $host,
            dbPort: $port,
            dbName: self::env('DB_NAME', 'catalogo_ecommerce'),
            dbUser: self::env('DB_USER', 'root'),
            dbPass: self::env('DB_PASS'),
            mailEnabled: filter_var(self::env('MAIL_ENABLED', 'false'), FILTER_VALIDATE_BOOLEAN),
            mailHost: self::env('MAIL_HOST', 'smtp.gmail.com'),
            mailPort: (int) self::env('MAIL_PORT', '587'),
            mailEncryption: strtolower(self::env('MAIL_ENCRYPTION', 'tls')),
            mailUser: $mailUser,
            mailPass: self::env('MAIL_PASS'),
            mailFrom: self::env('MAIL_FROM', $mailUser),
            mailFromName: self::env('MAIL_FROM_NAME', 'TechnoStore'),
            appUrl: rtrim($appUrl, '/')
        );
    }

    private static function env(string $name, string $default = ''): string
    {
        $value = getenv($name);

        return $value === false ? $default : $value;
    }

    private static function detectAppUrl(array $server): string
    {
        $host = (string) ($server['HTTP_HOST'] ?? $server['SERVER_NAME'] ?? 'localhost');
        if (!preg_match('/\A[a-z0-9.-]+(?::[0-9]{1,5})?\z/i', $host)) {
            $host = (string) ($server['SERVER_NAME'] ?? 'localhost');
        }
        $https = !empty($server['HTTPS']) && strtolower((string) $server['HTTPS']) !== 'off';
        $scriptPath = str_replace('\\', '/', (string) ($server['SCRIPT_NAME'] ?? '/index.php'));
        $basePath = (string) preg_replace('#/backend/endpoints$#', '', dirname($scriptPath));

        return ($https ? 'https' : 'http') . '://' . $host . ($basePath === '/' ? '' : rtrim($basePath, '/'));
    }
}

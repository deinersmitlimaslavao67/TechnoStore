<?php

namespace App\Core;

use PDO;
use PDOException;
use RuntimeException;

/**
 * Conexión única PDO a MySQL mediante patrón Singleton.
 */
final class Database
{
    private static ?self $instance = null;
    private ?PDO $connection = null;

    private function __construct()
    {
        try {
            $host = defined('DB_HOST') ? (string) DB_HOST : '127.0.0.1';
            $port = defined('DB_PORT') ? (int) DB_PORT : 3306;

            if (preg_match('/^(.+):([0-9]+)$/', $host, $matches)) {
                $host = $matches[1];
                $port = (int) $matches[2];
            }

            $dbName = defined('DB_NAME') ? (string) DB_NAME : 'catalogo_ecommerce';
            $dbUser = defined('DB_USER') ? (string) DB_USER : 'root';
            $dbPass = defined('DB_PASS') ? (string) DB_PASS : '';

            $this->connection = new PDO(
                'mysql:host=' . $host . ';port=' . $port . ';dbname=' . $dbName . ';charset=utf8mb4',
                $dbUser,
                $dbPass,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]
            );
        } catch (PDOException $e) {
            error_log('[TechnoStore] Error de conexión a MySQL: ' . $e->getMessage());
            $this->connection = null;
        }
    }

    private function __clone()
    {
    }

    public function __wakeup(): void
    {
        throw new RuntimeException('No se puede deserializar la instancia de Database.');
    }

    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    public static function getConnection(): ?PDO
    {
        return self::getInstance()->connection;
    }
}

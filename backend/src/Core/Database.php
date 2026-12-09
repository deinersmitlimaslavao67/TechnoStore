<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use RuntimeException;

/**
 * Conexión única PDO a MySQL mediante patrón Singleton configurable vía Config.
 */
final class Database
{
    private static ?self $instance = null;
    private ?PDO $connection = null;

    private function __construct(Config $config)
    {
        try {
            $this->connection = new PDO(
                'mysql:host=' . $config->dbHost . ';port=' . $config->dbPort . ';dbname=' . $config->dbName . ';charset=utf8mb4',
                $config->dbUser,
                $config->dbPass,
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

    public static function getInstance(?Config $config = null): self
    {
        if (self::$instance === null) {
            self::$instance = new self($config ?? Config::fromEnv());
        }

        return self::$instance;
    }

    public static function getConnection(?Config $config = null): ?PDO
    {
        return self::getInstance($config)->connection;
    }
}

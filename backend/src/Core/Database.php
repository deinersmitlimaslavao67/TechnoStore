<?php

declare(strict_types=1);

namespace App\Core;

use App\Domain\Exception\DomainException;
use PDO;
use PDOException;

/**
 * Fábrica de conexión PDO a MySQL registrada en Container. Lanza excepción si falla la conexión.
 */
final class Database
{
    private ?PDO $connection = null;

    public function __construct(private readonly Config $config)
    {
    }

    public function pdo(): PDO
    {
        if ($this->connection instanceof PDO) {
            return $this->connection;
        }

        try {
            $this->connection = new PDO(
                'mysql:host=' . $this->config->dbHost . ';port=' . $this->config->dbPort . ';dbname=' . $this->config->dbName . ';charset=utf8mb4',
                $this->config->dbUser,
                $this->config->dbPass,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]
            );
            return $this->connection;
        } catch (PDOException $e) {
            error_log('[TechnoStore] Error de conexión a MySQL: ' . $e->getMessage());
            throw new DomainException(
                'No se pudo conectar a MySQL. Verifica la configuración de base de datos.',
                500,
                $e
            );
        }
    }

    public static function getConnection(?Config $config = null): PDO
    {
        return (new self($config ?? Config::fromEnv()))->pdo();
    }
}

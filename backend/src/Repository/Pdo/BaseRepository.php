<?php

declare(strict_types=1);

namespace App\Repository\Pdo;

use PDO;

/**
 * Repositorio base PDO con implementación única y centralizada de consulta y ejecución.
 */
abstract class BaseRepository
{
    public function __construct(protected PDO $db)
    {
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function fetchAll(string $sql, array $params = []): array
    {
        $st = $this->db->prepare($sql);
        $st->execute($params);
        $rows = $st->columnCount() ? $st->fetchAll() : [];
        $st->closeCursor();

        return $rows;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function fetchOne(string $sql, array $params = []): ?array
    {
        $rows = $this->fetchAll($sql, $params);

        return $rows[0] ?? null;
    }

    protected function execute(string $sql, array $params = []): void
    {
        $st = $this->db->prepare($sql);
        $st->execute($params);
        $st->closeCursor();
    }

    protected function lastInsertId(): int
    {
        return (int) $this->db->lastInsertId();
    }
}

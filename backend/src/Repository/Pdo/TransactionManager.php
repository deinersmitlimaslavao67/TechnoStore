<?php

declare(strict_types=1);

namespace App\Repository\Pdo;

use App\Repository\Contract\TransactionManagerInterface;
use PDO;
use Throwable;

/**
 * Gestor inyectable de transacciones PDO con soporte para transacciones anidadas vía savepoints.
 */
class TransactionManager implements TransactionManagerInterface
{
    private int $depth = 0;

    public function __construct(private PDO $db)
    {
    }

    public function transaction(callable $callback): mixed
    {
        $isRoot = ($this->depth === 0);
        $savepoint = 'sp_' . $this->depth;

        if ($isRoot) {
            $this->db->beginTransaction();
        } else {
            $this->db->exec('SAVEPOINT ' . $savepoint);
        }

        $this->depth++;

        try {
            $result = $callback();
            if ($isRoot) {
                $this->db->commit();
            } else {
                $this->db->exec('RELEASE SAVEPOINT ' . $savepoint);
            }

            return $result;
        } catch (Throwable $e) {
            if ($isRoot) {
                if ($this->db->inTransaction()) {
                    $this->db->rollBack();
                }
            } else {
                $this->db->exec('ROLLBACK TO SAVEPOINT ' . $savepoint);
            }
            throw $e;
        } finally {
            $this->depth--;
        }
    }

    public function depth(): int
    {
        return $this->depth;
    }

    public function inTransaction(): bool
    {
        return $this->depth > 0 || $this->db->inTransaction();
    }
}

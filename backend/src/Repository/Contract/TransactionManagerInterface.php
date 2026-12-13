<?php

declare(strict_types=1);

namespace App\Repository\Contract;

/**
 * Contrato para ejecutar operaciones atómicas dentro de una transacción.
 */
interface TransactionManagerInterface
{
    public function transaction(callable $callback): mixed;
}

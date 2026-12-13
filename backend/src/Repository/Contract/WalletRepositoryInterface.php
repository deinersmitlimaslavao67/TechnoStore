<?php

declare(strict_types=1);

namespace App\Repository\Contract;

use App\Domain\Enum\TransactionType;

/**
 * Contrato de acceso a datos para billetera digital, movimientos y comprobantes.
 */
interface WalletRepositoryInterface
{
    public function getBalance(int $userId): float;

    public function getBalanceForUpdate(int $userId): ?float;

    public function getDailyRechargeTotal(int $userId): float;

    public function adjustBalance(int $userId, float $delta): void;

    public function insertTransaction(
        int $userId,
        ?int $orderId,
        TransactionType $type,
        float $amount,
        float $balanceBefore,
        float $balanceAfter
    ): int;

    public function insertReceipt(int $orderId, int $userId, int $transactionId, float $amount): int;

    public function setReceiptNumber(int $receiptId, string $number): void;

    public function findPaymentTransactionForOrder(int $orderId): ?array;

    public function hasRefundForOrder(int $orderId): bool;

    public function listMovementsByUser(int $userId): array;

    public function findReceiptByOrder(int $orderId): ?array;

    public function getOrderItemsForReceipt(int $orderId): array;
}

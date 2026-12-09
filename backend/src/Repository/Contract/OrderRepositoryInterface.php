<?php

declare(strict_types=1);

namespace App\Repository\Contract;

/**
 * Contrato de acceso a datos para pedidos y sus ítems.
 */
interface OrderRepositoryInterface
{
    public function listByUser(int $userId): array;

    public function listAllForAdmin(): array;

    public function belongsToUser(int $orderId, int $userId): bool;

    public function getDetailItems(int $orderId): array;

    public function findForUpdate(int $orderId, ?int $userId = null): ?array;

    public function getItemsForUpdate(int $orderId): array;

    public function deductProductStock(int $productId, int $quantity): void;

    public function restoreStockForOrder(int $orderId): void;

    public function freezeItemPrices(int $orderId): void;

    public function markConfirmed(
        int $orderId,
        string $estado,
        string $metodoPago,
        string $direccion,
        string $pais,
        string $ciudad,
        string $barrio
    ): void;

    public function updateStatus(int $orderId, string $estado): void;

    public function calculateTotal(int $orderId): float;
}

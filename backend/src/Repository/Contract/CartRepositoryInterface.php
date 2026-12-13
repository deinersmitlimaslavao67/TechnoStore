<?php

declare(strict_types=1);

namespace App\Repository\Contract;

/**
 * Contrato de acceso a datos para el carrito de compras.
 */
interface CartRepositoryInterface
{
    public function findActiveCartId(int $userId): ?int;

    public function getItems(int $userId): array;

    /**
     * @return array{direccion: string, pais: string, ciudad: string, barrio: string}
     */
    public function getShippingAddress(int $userId): array;

    public function addItem(int $userId, int $productId, int $quantity): void;

    public function findActiveProductStock(int $productId): ?int;

    public function updateItemQuantity(int $cartId, int $productId, int $quantity): void;

    public function removeItem(int $cartId, int $productId): void;

    public function clear(int $userId): void;
}

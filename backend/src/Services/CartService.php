<?php

declare(strict_types=1);

namespace App\Services;

use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Repository\Contract\CartRepositoryInterface;

/**
 * Servicio de lógica de aplicación para el carrito de compras.
 */
class CartService
{
    public function __construct(private CartRepositoryInterface $carts)
    {
    }

    /**
     * @return array{data: array, direccion: string, pais: string, ciudad: string, barrio: string}
     */
    public function getCart(int $userId): array
    {
        $items = $this->carts->getItems($userId);
        $address = $this->carts->getShippingAddress($userId);

        return [
            'data'      => $items,
            'direccion' => $address['direccion'],
            'pais'      => $address['pais'],
            'ciudad'    => $address['ciudad'],
            'barrio'    => $address['barrio'],
        ];
    }

    public function addItem(int $userId, int $productId, int $quantity = 1): void
    {
        $this->carts->addItem($userId, $productId, max(1, $quantity));
    }

    public function updateItemQuantity(int $userId, int $productId, int $quantity): void
    {
        $cartId = $this->carts->findActiveCartId($userId);
        if (!$cartId) {
            throw new ValidationException('Tu carrito está vacío');
        }

        if ($quantity <= 0) {
            $this->carts->removeItem($cartId, $productId);
            return;
        }

        $stock = $this->carts->findActiveProductStock($productId);
        if ($stock === null) {
            throw new NotFoundException('El producto ya no está disponible');
        }
        if ($quantity > $stock) {
            throw new ValidationException("Solo hay $stock unidades disponibles");
        }

        $this->carts->updateItemQuantity($cartId, $productId, $quantity);
    }

    public function clear(int $userId): void
    {
        $this->carts->clear($userId);
    }
}

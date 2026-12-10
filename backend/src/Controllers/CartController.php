<?php

namespace App\Controllers;

use App\Core\Response;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Repository\Contract\CartRepositoryInterface;
use App\Services\AuthService;

/**
 * Controlador del carrito de compras del usuario autenticado.
 */
class CartController
{
    public function __construct(
        private CartRepositoryInterface $carts,
        private AuthService $auth
    ) {
    }

    public function view(): void
    {
        $user = $this->auth->needAuth();
        $userId = (int) $user['id_usuario'];
        $items = $this->carts->getItems($userId);
        $address = $this->carts->getShippingAddress($userId);

        Response::json([
            'data'      => $items,
            'direccion' => $address['direccion'],
            'pais'      => $address['pais'],
            'ciudad'    => $address['ciudad'],
            'barrio'    => $address['barrio'],
        ]);
    }

    public function add(array $input): void
    {
        $user = $this->auth->needAuth();
        $productId = (int) ($input['id_producto'] ?? 0);
        $quantity  = max(1, (int) ($input['cantidad'] ?? 1));

        $this->carts->addItem((int) $user['id_usuario'], $productId, $quantity);
        Response::json(['message' => 'Producto añadido al carrito']);
    }

    public function update(array $input): void
    {
        $user = $this->auth->needAuth();
        $productId = (int) ($input['id_producto'] ?? 0);
        $quantity  = (int) ($input['cantidad'] ?? 0);

        $cartId = $this->carts->findActiveCartId((int) $user['id_usuario']);
        if (!$cartId) {
            throw new ValidationException('Tu carrito está vacío');
        }

        if ($quantity <= 0) {
            $this->carts->removeItem($cartId, $productId);
            Response::json();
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
        Response::json();
    }

    public function clear(): void
    {
        $user = $this->auth->needAuth();
        $this->carts->clear((int) $user['id_usuario']);
        Response::json();
    }
}

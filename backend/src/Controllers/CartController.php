<?php

namespace App\Controllers;

use App\Core\Response;
use App\Models\Cart;
use App\Services\AuthService;
use RuntimeException;

/**
 * Controlador del carrito de compras del usuario autenticado.
 */
class CartController
{
    public function __construct(private Cart $carts)
    {
    }

    public function view(): void
    {
        $user = AuthService::needAuth();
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
        $user = AuthService::needAuth();
        $productId = (int) ($input['id_producto'] ?? 0);
        $quantity  = max(1, (int) ($input['cantidad'] ?? 1));

        $this->carts->addItem((int) $user['id_usuario'], $productId, $quantity);
        Response::json(['message' => 'Producto añadido al carrito']);
    }

    public function update(array $input): void
    {
        $user = AuthService::needAuth();
        $productId = (int) ($input['id_producto'] ?? 0);
        $quantity  = (int) ($input['cantidad'] ?? 0);

        try {
            $this->carts->updateItemQuantity((int) $user['id_usuario'], $productId, $quantity);
        } catch (RuntimeException $e) {
            Response::error($e->getMessage(), (int) $e->getCode() ?: 400);
        }

        Response::json();
    }

    public function clear(): void
    {
        $user = AuthService::needAuth();
        $this->carts->clear((int) $user['id_usuario']);
        Response::json();
    }
}

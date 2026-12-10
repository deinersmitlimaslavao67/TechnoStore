<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Services\AuthService;
use App\Services\CartService;

/**
 * Controlador del carrito de compras del usuario autenticado.
 */
class CartController
{
    public function __construct(
        private CartService $cartService,
        private AuthService $auth
    ) {
    }

    public function view(Request $request): void
    {
        $user = $this->auth->needAuth();
        Response::json($this->cartService->getCart((int) $user['id_usuario']));
    }

    public function add(Request $request): void
    {
        $user = $this->auth->needAuth();
        $productId = (int) $request->input('id_producto', '0');
        $quantity  = max(1, (int) $request->input('cantidad', '1'));

        $this->cartService->addItem((int) $user['id_usuario'], $productId, $quantity);
        Response::json(['message' => 'Producto añadido al carrito']);
    }

    public function update(Request $request): void
    {
        $user = $this->auth->needAuth();
        $productId = (int) $request->input('id_producto', '0');
        $quantity  = (int) $request->input('cantidad', '0');

        $this->cartService->updateItemQuantity((int) $user['id_usuario'], $productId, $quantity);
        Response::json();
    }

    public function clear(Request $request): void
    {
        $user = $this->auth->needAuth();
        $this->cartService->clear((int) $user['id_usuario']);
        Response::json();
    }
}

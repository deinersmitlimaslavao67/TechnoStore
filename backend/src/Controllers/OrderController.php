<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Response;
use App\Domain\Enum\Role;
use App\Services\AuthService;
use App\Services\CheckoutRequest;
use App\Services\OrderService;

/**
 * Controlador de pedidos de clientes y administración de pedidos.
 */
class OrderController
{
    public function __construct(
        private OrderService $orderService,
        private AuthService $auth
    ) {
    }

    public function listUserOrders(): void
    {
        $user = $this->auth->needAuth();
        Response::json(['data' => $this->orderService->getUserOrders((int) $user['id_usuario'])]);
    }

    public function detail(array $input): void
    {
        $user = $this->auth->needAuth();
        $orderId = (int) ($input['id_pedido'] ?? 0);
        $isAdmin = ($user['rol'] ?? '') === Role::Administrador->value;

        $items = $this->orderService->getOrderDetail($orderId, (int) $user['id_usuario'], $isAdmin);
        Response::json(['data' => $items]);
    }

    public function confirm(array $input): void
    {
        $user = $this->auth->needAuth();
        $request = CheckoutRequest::fromArray($input);

        $result = $this->orderService->confirmOrder((int) $user['id_usuario'], $request);
        Response::json($result);
    }

    public function cancel(array $input): void
    {
        $user = $this->auth->needAuth();
        $orderId = (int) ($input['id_pedido'] ?? 0);

        $correoEnviado = $this->orderService->cancelByUser($orderId, (int) $user['id_usuario']);
        Response::json(['correo_enviado' => $correoEnviado]);
    }

    public function listAdmin(): void
    {
        $this->auth->needAdmin();
        Response::json(['data' => $this->orderService->getAdminOrders()]);
    }

    public function changeStatus(array $input): void
    {
        $this->auth->needAdmin();
        $orderId   = (int) ($input['id_pedido'] ?? 0);
        $newStatus = trim((string) ($input['estado'] ?? ''));

        $correoEnviado = $this->orderService->changeStatusByAdmin($orderId, $newStatus);
        Response::json(['correo_enviado' => $correoEnviado]);
    }
}

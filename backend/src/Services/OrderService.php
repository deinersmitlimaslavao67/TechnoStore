<?php

declare(strict_types=1);

namespace App\Services;

use App\Domain\Entity\Order as OrderEntity;
use App\Domain\Enum\OrderStatus;
use App\Domain\Enum\PaymentMethod;
use App\Domain\Enum\TransactionType;
use App\Domain\Event\EventDispatcher;
use App\Domain\Event\EventDispatcherInterface;
use App\Domain\Event\OrderStatusChanged;
use App\Domain\Exception\ForbiddenException;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\ValueObject\Money;
use App\Repository\Contract\CartRepositoryInterface;
use App\Repository\Contract\OrderRepositoryInterface;
use App\Repository\Contract\TransactionManagerInterface;

/**
 * Servicio de lógica de negocio para pedidos: flujo de compra, máquina de estados,
 * descuento/devolución de stock, billetera digital por interfaz y eventos post-commit.
 */
class OrderService
{
    private EventDispatcherInterface $events;

    public function __construct(
        private OrderRepositoryInterface $orders,
        private CartRepositoryInterface $carts,
        private TransactionManagerInterface $transactions,
        private WalletServiceInterface $walletService,
        private OrderNotifierInterface $orderNotifier,
        ?EventDispatcherInterface $events = null
    ) {
        $this->events = $events ?? self::createDefaultDispatcher($this->orderNotifier);
    }

    public function getUserOrders(int $userId): array
    {
        return $this->orders->listByUser($userId);
    }

    public function getAdminOrders(): array
    {
        return $this->orders->listAllForAdmin();
    }

    public function getOrderDetail(int $orderId, int $requestUserId, bool $isAdmin): array
    {
        if (!$isAdmin && !$this->orders->belongsToUser($orderId, $requestUserId)) {
            throw new ForbiddenException('Ese pedido no es tuyo');
        }

        return $this->orders->getDetailItems($orderId);
    }

    public function canTransition(string|OrderStatus $currentStatus, string|OrderStatus $nextStatus): bool
    {
        $current = $currentStatus instanceof OrderStatus ? $currentStatus : OrderStatus::tryFrom($currentStatus);
        $next = $nextStatus instanceof OrderStatus ? $nextStatus : OrderStatus::tryFrom($nextStatus);

        return $current !== null && $next !== null && $current->canTransitionTo($next);
    }

    public function confirmOrder(int $userId, CheckoutRequest|array $input): array
    {
        $request = $input instanceof CheckoutRequest ? $input : CheckoutRequest::fromArray($input);

        $cartId = $this->carts->findActiveCartId($userId);
        if (!$cartId) {
            throw new ValidationException('Tu carrito está vacío');
        }

        $result = $this->transactions->transaction(function () use ($cartId, $userId, $request): array {
            // Bloquea el pedido para evitar doble cobro ante peticiones concurrentes
            $orderRow = $this->orders->findForUpdate($cartId);
            if (!$orderRow || OrderStatus::tryFrom((string) ($orderRow['estado'] ?? '')) !== OrderStatus::Carrito) {
                throw new ValidationException('Este pedido ya fue procesado');
            }

            $items = $this->orders->getItemsForUpdate($cartId);
            if (!$items) {
                throw new ValidationException('Tu carrito está vacío');
            }

            foreach ($items as $item) {
                if ((int) $item['cantidad'] > (int) $item['stock']) {
                    throw new ValidationException(
                        "Stock insuficiente de {$item['nombre']} (quedan {$item['stock']})"
                    );
                }
            }

            $orderEntity = OrderEntity::fromArray($orderRow, $items);
            $previousStatus = $orderEntity->status;
            $orderEntity->confirm($request->paymentMethod, $request->shippingAddress);

            foreach ($items as $item) {
                $this->orders->deductProductStock((int) $item['id_producto'], (int) $item['cantidad']);
            }

            // Congela el precio unitario de compra y fija el estado inicial según método de pago
            $this->orders->freezeItemPrices($cartId);
            $this->orders->markConfirmed(
                $cartId,
                $orderEntity->status->value,
                $request->paymentMethod->value,
                $request->shippingAddress->street,
                $request->shippingAddress->country,
                $request->shippingAddress->city,
                $request->shippingAddress->neighborhood
            );

            $paymentData = [];
            if ($request->paymentMethod->isDigital()) {
                $total = Money::fromFloat($this->orders->calculateTotal($cartId));
                $mov = $this->walletService->moverSaldo($userId, TransactionType::Pago->value, $total->amount, $cartId);
                $comprobante = $this->walletService->emitirComprobante($cartId, $userId, $mov['id'], $total->amount);

                $paymentData = [
                    'comprobante' => $comprobante,
                    'saldo'       => $mov['saldo'],
                ];
            }

            return [
                'paymentData'    => $paymentData,
                'previousStatus' => $previousStatus,
                'newStatus'      => $orderEntity->status,
            ];
        });

        $correoEnviado = $this->dispatchStatusChanged(
            orderId: $cartId,
            previousStatus: $result['previousStatus'],
            newStatus: $result['newStatus'],
            paymentMethod: $request->paymentMethod
        );

        return ['id_pedido' => $cartId, 'correo_enviado' => $correoEnviado] + $result['paymentData'];
    }

    public function cancelByUser(int $orderId, int $userId): bool
    {
        $transition = $this->transactions->transaction(function () use ($orderId, $userId): array {
            $orderRow = $this->orders->findForUpdate($orderId, $userId);
            if (!$orderRow) {
                throw new NotFoundException('Pedido no encontrado');
            }

            $orderEntity = OrderEntity::fromArray($orderRow);
            if ($orderEntity->status !== OrderStatus::Pendiente) {
                throw new ValidationException('Solo puedes cancelar pedidos pendientes');
            }

            $previousStatus = $orderEntity->status;
            $orderEntity->cancel();
            $this->orders->restoreStockForOrder($orderId);
            if ($orderEntity->paymentMethod === PaymentMethod::DineroDigital) {
                $this->walletService->reembolsarPedido($orderId);
            }
            $this->orders->updateStatus($orderId, $orderEntity->status->value);

            return [
                'previousStatus' => $previousStatus,
                'newStatus'      => $orderEntity->status,
                'paymentMethod'  => $orderEntity->paymentMethod,
            ];
        });

        return $this->dispatchStatusChanged(
            orderId: $orderId,
            previousStatus: $transition['previousStatus'],
            newStatus: $transition['newStatus'],
            paymentMethod: $transition['paymentMethod']
        );
    }

    public function changeStatusByAdmin(int $orderId, string|OrderStatus $newStatus): bool
    {
        $transition = $this->transactions->transaction(function () use ($orderId, $newStatus): array {
            $orderRow = $this->orders->findForUpdate($orderId);
            if (!$orderRow) {
                throw new NotFoundException('Pedido no encontrado');
            }

            $orderEntity = OrderEntity::fromArray($orderRow);
            $previousStatus = $orderEntity->status;
            $targetStatus = $newStatus instanceof OrderStatus ? $newStatus : OrderStatus::tryFrom($newStatus);
            if ($targetStatus === null) {
                throw new ValidationException(
                    "No se puede pasar un pedido de {$previousStatus->value} a {$newStatus}"
                );
            }

            $orderEntity->transitionTo($targetStatus);

            if ($orderEntity->status === OrderStatus::Cancelado) {
                $this->orders->restoreStockForOrder($orderId);
                if ($orderEntity->paymentMethod === PaymentMethod::DineroDigital) {
                    $this->walletService->reembolsarPedido($orderId);
                }
            }

            $this->orders->updateStatus($orderId, $orderEntity->status->value);

            return [
                'previousStatus' => $previousStatus,
                'newStatus'      => $orderEntity->status,
                'paymentMethod'  => $orderEntity->paymentMethod,
            ];
        });

        return $this->dispatchStatusChanged(
            orderId: $orderId,
            previousStatus: $transition['previousStatus'],
            newStatus: $transition['newStatus'],
            paymentMethod: $transition['paymentMethod']
        );
    }

    private function dispatchStatusChanged(
        int $orderId,
        OrderStatus $previousStatus,
        OrderStatus $newStatus,
        ?PaymentMethod $paymentMethod = null
    ): bool {
        $results = $this->events->dispatch(new OrderStatusChanged(
            orderId: $orderId,
            previousStatus: $previousStatus,
            newStatus: $newStatus,
            paymentMethod: $paymentMethod
        ));

        foreach ($results as $result) {
            if (is_bool($result)) {
                return $result;
            }
        }

        return false;
    }

    private static function createDefaultDispatcher(OrderNotifierInterface $notifier): EventDispatcherInterface
    {
        $dispatcher = new EventDispatcher();
        $dispatcher->listen(
            OrderStatusChanged::class,
            new OrderStatusNotificationListener($notifier)
        );

        return $dispatcher;
    }
}

<?php

namespace App\Services;

use App\Domain\Entity\Order as OrderEntity;
use App\Domain\Enum\OrderStatus;
use App\Domain\Enum\PaymentMethod;
use App\Domain\Enum\TransactionType;
use App\Domain\Exception\ForbiddenException;
use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\Money;
use App\Repository\Contract\CartRepositoryInterface;
use App\Repository\Contract\OrderRepositoryInterface;
use App\Repository\Pdo\TransactionManager;
use InvalidArgumentException;
use RuntimeException;

/**
 * Servicio de lógica de negocio para pedidos: flujo de compra, máquina de estados,
 * descuento/devolución de stock, pagos/reembolsos con billetera digital y notificaciones.
 */
class OrderService
{
    public function __construct(
        private OrderRepositoryInterface $orders,
        private CartRepositoryInterface $carts,
        private TransactionManager $transactions,
        private WalletService $walletService,
        private MailerService $mailer
    ) {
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

    public function canTransition(string $currentStatus, string $nextStatus): bool
    {
        $current = OrderStatus::tryFrom($currentStatus);
        $next = OrderStatus::tryFrom($nextStatus);

        return $current !== null && $next !== null && $current->canTransitionTo($next);
    }

    public function confirmOrder(int $userId, array $input): array
    {
        $cartId = $this->carts->findActiveCartId($userId);
        if (!$cartId) {
            throw new InvalidArgumentException('Tu carrito está vacío', 400);
        }

        $shippingAddress = Address::forShipping(
            (string) ($input['pais_envio'] ?? ''),
            (string) ($input['ciudad_envio'] ?? ''),
            (string) ($input['barrio_envio'] ?? ''),
            (string) ($input['direccion_envio'] ?? '')
        );

        $paymentMethod = PaymentMethod::tryFrom(trim((string) ($input['metodo_pago'] ?? '')));
        if ($paymentMethod === null) {
            throw new InvalidArgumentException('Elige un método de pago', 400);
        }

        $paymentData = $this->transactions->transaction(function () use ($cartId, $userId, $shippingAddress, $paymentMethod) {
            // Bloquea el pedido para evitar doble cobro ante peticiones concurrentes
            $orderRow = $this->orders->findForUpdate($cartId);
            if (!$orderRow || OrderStatus::tryFrom((string) ($orderRow['estado'] ?? '')) !== OrderStatus::Carrito) {
                throw new RuntimeException('Este pedido ya fue procesado', 400);
            }

            $items = $this->orders->getItemsForUpdate($cartId);
            if (!$items) {
                throw new RuntimeException('Tu carrito está vacío', 400);
            }

            foreach ($items as $item) {
                if ((int) $item['cantidad'] > (int) $item['stock']) {
                    throw new RuntimeException(
                        "Stock insuficiente de {$item['nombre']} (quedan {$item['stock']})",
                        400
                    );
                }
            }

            $orderEntity = OrderEntity::fromArray($orderRow, $items);
            $orderEntity->confirm($paymentMethod, $shippingAddress);

            foreach ($items as $item) {
                $this->orders->deductProductStock((int) $item['id_producto'], (int) $item['cantidad']);
            }

            // Congela el precio unitario de compra y fija el estado inicial según método de pago
            $this->orders->freezeItemPrices($cartId);
            $this->orders->markConfirmed(
                $cartId,
                $orderEntity->status->value,
                $paymentMethod->value,
                $shippingAddress->street,
                $shippingAddress->country,
                $shippingAddress->city,
                $shippingAddress->neighborhood
            );

            if (!$paymentMethod->isDigital()) {
                return [];
            }

            $total = Money::fromFloat($this->orders->calculateTotal($cartId));
            $mov = $this->walletService->moverSaldo($userId, TransactionType::Pago->value, $total->amount, $cartId);
            $comprobante = $this->walletService->emitirComprobante($cartId, $userId, $mov['id'], $total->amount);

            return [
                'comprobante' => $comprobante,
                'saldo'       => $mov['saldo'],
            ];
        });

        $correoEnviado = $this->notifyOrder($cartId);

        return ['id_pedido' => $cartId, 'correo_enviado' => $correoEnviado] + $paymentData;
    }

    public function cancelByUser(int $orderId, int $userId): bool
    {
        $this->transactions->transaction(function () use ($orderId, $userId) {
            $orderRow = $this->orders->findForUpdate($orderId, $userId);
            if (!$orderRow) {
                throw new RuntimeException('Pedido no encontrado', 404);
            }

            $orderEntity = OrderEntity::fromArray($orderRow);
            if ($orderEntity->status !== OrderStatus::Pendiente) {
                throw new RuntimeException('Solo puedes cancelar pedidos pendientes', 400);
            }

            $orderEntity->cancel();
            $this->orders->restoreStockForOrder($orderId);
            if ($orderEntity->paymentMethod === PaymentMethod::DineroDigital) {
                $this->walletService->reembolsarPedido($orderId);
            }
            $this->orders->updateStatus($orderId, $orderEntity->status->value);
        });

        return $this->notifyOrder($orderId);
    }

    public function changeStatusByAdmin(int $orderId, string $newStatus): bool
    {
        $this->transactions->transaction(function () use ($orderId, $newStatus) {
            $orderRow = $this->orders->findForUpdate($orderId);
            if (!$orderRow) {
                throw new RuntimeException('Pedido no encontrado', 404);
            }

            $orderEntity = OrderEntity::fromArray($orderRow);
            $targetStatus = OrderStatus::tryFrom($newStatus);
            if ($targetStatus === null) {
                throw new RuntimeException(
                    "No se puede pasar un pedido de {$orderEntity->status->value} a {$newStatus}",
                    400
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
        });

        return $this->notifyOrder($orderId);
    }

    private function notifyOrder(int $orderId): bool
    {
        return $this->mailer->notifyOrder($orderId);
    }
}

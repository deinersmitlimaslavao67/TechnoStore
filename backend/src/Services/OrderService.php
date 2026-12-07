<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\Order;
use InvalidArgumentException;
use RuntimeException;

/**
 * Servicio de lógica de negocio para pedidos: flujo de compra, máquina de estados,
 * descuento/devolución de stock, pagos/reembolsos con billetera digital y notificaciones.
 */
class OrderService
{
    public const ESTADO_CARRITO   = 'CARRITO';
    public const ESTADO_PENDIENTE = 'PENDIENTE';
    public const ESTADO_PAGADO    = 'PAGADO';
    public const ESTADO_ENVIADO   = 'ENVIADO';
    public const ESTADO_ENTREGADO = 'ENTREGADO';
    public const ESTADO_CANCELADO = 'CANCELADO';

    /** @var array<string, string[]> */
    public const TRANSICIONES = [
        self::ESTADO_PENDIENTE => [self::ESTADO_PAGADO, self::ESTADO_CANCELADO],
        self::ESTADO_PAGADO    => [self::ESTADO_ENVIADO, self::ESTADO_CANCELADO],
        self::ESTADO_ENVIADO   => [self::ESTADO_ENTREGADO, self::ESTADO_CANCELADO],
        self::ESTADO_ENTREGADO => [],
        self::ESTADO_CANCELADO => [],
    ];

    /** @var string[] */
    public const METODOS_PAGO = [
        'Tarjeta crédito',
        'PSE',
        'Nequi',
        'Contraentrega',
        WalletService::METODO_DIGITAL,
    ];

    public function __construct(
        private Order $orders,
        private Cart $carts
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
            throw new RuntimeException('Ese pedido no es tuyo', 403);
        }

        return $this->orders->getDetailItems($orderId);
    }

    public function canTransition(string $currentStatus, string $nextStatus): bool
    {
        return in_array($nextStatus, self::TRANSICIONES[$currentStatus] ?? [], true);
    }

    public function confirmOrder(int $userId, array $input): array
    {
        $cartId = $this->carts->findActiveCartId($userId);
        if (!$cartId) {
            throw new InvalidArgumentException('Tu carrito está vacío', 400);
        }

        $shipping = $this->validateCheckoutInput($input);
        $digital = ($shipping['metodo_pago'] === WalletService::METODO_DIGITAL);

        $paymentData = $this->orders->transaction(function () use ($cartId, $userId, $shipping, $digital) {
            // Bloquea el pedido para evitar doble cobro ante peticiones concurrentes
            $order = $this->orders->findForUpdate($cartId);
            if (($order['estado'] ?? null) !== self::ESTADO_CARRITO) {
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

            foreach ($items as $item) {
                $this->orders->deductProductStock((int) $item['id_producto'], (int) $item['cantidad']);
            }

            // Congela el precio unitario de compra y fija el estado inicial según método de pago
            $this->orders->freezeItemPrices($cartId);
            $initialStatus = $digital ? self::ESTADO_PAGADO : self::ESTADO_PENDIENTE;
            $this->orders->markConfirmed(
                $cartId,
                $initialStatus,
                $shipping['metodo_pago'],
                $shipping['direccion_envio'],
                $shipping['pais_envio'],
                $shipping['ciudad_envio'],
                $shipping['barrio_envio']
            );

            if (!$digital) {
                return [];
            }

            $total = $this->orders->calculateTotal($cartId);
            $mov = WalletService::moverSaldo($userId, 'PAGO', $total, $cartId);
            $comprobante = WalletService::emitirComprobante($cartId, $userId, $mov['id'], $total);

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
        $this->orders->transaction(function () use ($orderId, $userId) {
            $order = $this->orders->findForUpdate($orderId, $userId);
            if (!$order) {
                throw new RuntimeException('Pedido no encontrado', 404);
            }
            if ($order['estado'] !== self::ESTADO_PENDIENTE) {
                throw new RuntimeException('Solo puedes cancelar pedidos pendientes', 400);
            }

            $this->orders->restoreStockForOrder($orderId);
            if (($order['metodo_pago'] ?? '') === WalletService::METODO_DIGITAL) {
                WalletService::reembolsarPedido($orderId);
            }
            $this->orders->updateStatus($orderId, self::ESTADO_CANCELADO);
        });

        return $this->notifyOrder($orderId);
    }

    public function changeStatusByAdmin(int $orderId, string $newStatus): bool
    {
        $this->orders->transaction(function () use ($orderId, $newStatus) {
            $order = $this->orders->findForUpdate($orderId);
            if (!$order) {
                throw new RuntimeException('Pedido no encontrado', 404);
            }

            $currentStatus = (string) $order['estado'];
            if (!$this->canTransition($currentStatus, $newStatus)) {
                throw new RuntimeException(
                    "No se puede pasar un pedido de {$currentStatus} a {$newStatus}",
                    400
                );
            }

            if ($newStatus === self::ESTADO_CANCELADO) {
                $this->orders->restoreStockForOrder($orderId);
                if (($order['metodo_pago'] ?? '') === WalletService::METODO_DIGITAL) {
                    WalletService::reembolsarPedido($orderId);
                }
            }

            $this->orders->updateStatus($orderId, $newStatus);
        });

        return $this->notifyOrder($orderId);
    }

    /**
     * @return array{direccion_envio: string, metodo_pago: string, pais_envio: string, ciudad_envio: string, barrio_envio: string}
     */
    private function validateCheckoutInput(array $input): array
    {
        $dir    = trim((string) ($input['direccion_envio'] ?? ''));
        $mp     = trim((string) ($input['metodo_pago'] ?? ''));
        $pais   = trim((string) ($input['pais_envio'] ?? ''));
        $ciudad = trim((string) ($input['ciudad_envio'] ?? ''));
        $barrio = trim((string) ($input['barrio_envio'] ?? ''));

        if (mb_strlen($dir) < 6) {
            throw new InvalidArgumentException('Escribe una dirección de envío válida', 400);
        }
        if (mb_strlen($dir) > 255) {
            throw new InvalidArgumentException('La dirección de envío es demasiado larga', 400);
        }
        if ($pais === '' || $ciudad === '' || $barrio === '') {
            throw new InvalidArgumentException('Completa país, ciudad y barrio', 400);
        }
        foreach ([$pais, $ciudad, $barrio] as $parte) {
            if (mb_strlen($parte) > 100) {
                throw new InvalidArgumentException('País, ciudad o barrio demasiado largos', 400);
            }
        }
        if (!in_array($mp, self::METODOS_PAGO, true)) {
            throw new InvalidArgumentException('Elige un método de pago', 400);
        }

        return [
            'direccion_envio' => $dir,
            'metodo_pago'     => $mp,
            'pais_envio'      => $pais,
            'ciudad_envio'    => $ciudad,
            'barrio_envio'    => $barrio,
        ];
    }

    private function notifyOrder(int $orderId): bool
    {
        return function_exists('notificarPedido') ? (bool) notificarPedido($orderId) : false;
    }
}

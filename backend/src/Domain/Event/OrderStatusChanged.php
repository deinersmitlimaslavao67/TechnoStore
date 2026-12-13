<?php

declare(strict_types=1);

namespace App\Domain\Event;

use App\Domain\Enum\OrderStatus;
use App\Domain\Enum\PaymentMethod;

/**
 * Evento de dominio emitido tras confirmar en BD un cambio de estado del pedido.
 */
final class OrderStatusChanged
{
    public function __construct(
        public readonly int $orderId,
        public readonly OrderStatus $previousStatus,
        public readonly OrderStatus $newStatus,
        public readonly ?PaymentMethod $paymentMethod = null
    ) {
    }
}

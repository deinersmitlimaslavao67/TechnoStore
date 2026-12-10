<?php

declare(strict_types=1);

namespace App\Services;

use App\Services\Contract\OrderNotifierInterface;

use App\Domain\Event\OrderStatusChanged;

/**
 * Listener encargado de notificar por correo al cliente cuando cambia el estado de un pedido.
 */
final class OrderStatusNotificationListener
{
    public function __construct(private OrderNotifierInterface $notifier)
    {
    }

    public function __invoke(OrderStatusChanged $event): bool
    {
        return $this->notifier->notifyOrder($event->orderId);
    }
}

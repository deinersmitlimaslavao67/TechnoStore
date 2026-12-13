<?php

declare(strict_types=1);

namespace App\Services\Contract;

/**
 * Contrato para notificar cambios de estado de un pedido sin acoplar OrderService a SMTP/MailerService.
 */
interface OrderNotifierInterface
{
    public function notifyOrder(int $orderId): bool;
}

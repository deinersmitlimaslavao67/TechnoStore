<?php

declare(strict_types=1);

namespace App\Infrastructure\Mail\Template;

/**
 * DTO con los datos de un pedido para renderizar su correo de notificación.
 */
final class OrderMailDto
{
    /**
     * @param array<int, array{nombre: string, cantidad: int, precio: float}> $items
     */
    public function __construct(
        public readonly int $orderId,
        public readonly string $status,
        public readonly string $customerName,
        public readonly string $customerEmail,
        public readonly string $paymentMethod,
        public readonly string $shippingAddress,
        public readonly string $storeName,
        public readonly array $items
    ) {
    }
}

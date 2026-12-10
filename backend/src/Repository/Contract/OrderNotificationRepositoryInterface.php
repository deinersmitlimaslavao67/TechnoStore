<?php

declare(strict_types=1);

namespace App\Repository\Contract;

use App\Infrastructure\Mail\Template\OrderMailDto;

/**
 * Contrato de acceso a datos para construir el DTO de notificación por correo de un pedido.
 */
interface OrderNotificationRepositoryInterface
{
    public function findOrderMailDto(int $orderId, string $defaultStoreName): ?OrderMailDto;
}

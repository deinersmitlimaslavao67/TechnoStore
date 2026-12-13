<?php

declare(strict_types=1);

namespace App\Services\Contract;

/**
 * Contrato de aplicación para el envío de notificaciones por correo electrónico.
 */
interface NotificationServiceInterface
{
    public function sendPasswordReset(string $correo, string $nombre, string $url): bool;

    public function notifyOrder(int $idPedido): bool;
}

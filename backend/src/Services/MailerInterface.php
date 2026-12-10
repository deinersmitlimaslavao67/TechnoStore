<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Contrato para el envío de correos electrónicos.
 */
interface MailerInterface
{
    public function sendPasswordReset(string $correo, string $nombre, string $url): bool;

    public function notifyOrder(int $idPedido): bool;
}

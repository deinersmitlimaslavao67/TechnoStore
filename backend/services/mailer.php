<?php

declare(strict_types=1);

/**
 * Wrapper de compatibilidad hacia App\Services\MailerService usando Container.
 */

require_once dirname(__DIR__) . '/src/autoload.php';

use App\Core\Container;
use App\Services\MailerService;

function mailerServiceInstance(): ?MailerService
{
    try {
        return Container::bootstrap()->get(MailerService::class);
    } catch (Throwable) {
        return null;
    }
}

function enviarRecuperacionPassword(string $correo, string $nombre, string $url): bool
{
    return mailerServiceInstance()?->sendPasswordRecovery($correo, $nombre, $url) ?? false;
}

function notificarPedido(int $idPedido): bool
{
    return mailerServiceInstance()?->notifyOrder($idPedido) ?? false;
}

function enviarRestablecimientoContrasena(string $correo, string $nombre, string $url): bool
{
    return mailerServiceInstance()?->sendPasswordReset($correo, $nombre, $url) ?? false;
}

<?php
/**
 * Wrapper de compatibilidad hacia App\Services\MailerService.
 */

require_once dirname(__DIR__) . '/src/autoload.php';

use App\Services\MailerService;

function enviarRecuperacionPassword(string $correo, string $nombre, string $url): bool
{
    return MailerService::sendPasswordRecovery($correo, $nombre, $url);
}

function notificarPedido(int $idPedido): bool
{
    return MailerService::notifyOrder($idPedido);
}

function enviarRestablecimientoContrasena(string $correo, string $nombre, string $url): bool
{
    return MailerService::sendPasswordReset($correo, $nombre, $url);
}

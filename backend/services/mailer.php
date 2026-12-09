<?php
/**
 * Wrapper de compatibilidad hacia App\Services\MailerService.
 */

require_once dirname(__DIR__) . '/src/autoload.php';

use App\Core\Database;
use App\Services\MailerService;

function mailerServiceInstance(): ?MailerService
{
    $db = Database::getConnection();

    return $db instanceof PDO ? new MailerService($db) : null;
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

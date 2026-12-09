<?php

namespace App\Controllers;

use App\Core\Response;
use App\Domain\Enum\Role;
use App\Services\AuthService;
use App\Services\WalletService;

/**
 * Controlador de la billetera digital (saldo, recargas, movimientos y comprobantes).
 */
class WalletController
{
    private static function param(array $params, string $key, string $default = ''): string
    {
        return isset($params[$key]) ? trim((string) $params[$key]) : $default;
    }

    public static function saldo(array $params = []): void
    {
        $u = AuthService::needAuth();
        Response::json(['saldo' => WalletService::getSaldo((int) $u['id_usuario'])]);
    }

    public static function recargar(array $params = []): void
    {
        // el cliente se recarga a sí mismo; el administrador puede recargar a otro usuario (id_usuario)
        $u = AuthService::needAuth();
        $targetParam = self::param($params, 'id_usuario');
        $dest = (($u['rol'] ?? '') === Role::Administrador->value && $targetParam !== '')
            ? (int) $targetParam
            : (int) $u['id_usuario'];

        $mov = WalletService::recargar($dest, self::param($params, 'monto'));
        Response::json(['saldo' => $mov['saldo'], 'message' => 'Recarga realizada']);
    }

    public static function movimientos(array $params = []): void
    {
        $u = AuthService::needAuth();
        Response::json(['data' => WalletService::getMovimientos((int) $u['id_usuario'])]);
    }

    public static function comprobante(array $params = []): void
    {
        $u = AuthService::needAuth();
        $idPedido = (int) self::param($params, 'id_pedido', '0');
        $isAdmin  = ($u['rol'] ?? '') === Role::Administrador->value;
        Response::json(['data' => WalletService::getComprobante($idPedido, (int) $u['id_usuario'], $isAdmin)]);
    }
}

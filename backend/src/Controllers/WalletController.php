<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Response;
use App\Domain\Enum\Role;
use App\Services\AuthService;
use App\Services\WalletService;
use InvalidArgumentException;
use RuntimeException;

/**
 * Controlador de la billetera digital (saldo, recargas, movimientos y comprobantes).
 */
class WalletController
{
    public function __construct(
        private WalletService $walletService,
        private AuthService $auth
    ) {
    }

    private function param(array $params, string $key, string $default = ''): string
    {
        return isset($params[$key]) ? trim((string) $params[$key]) : $default;
    }

    public function saldo(): void
    {
        $u = $this->auth->needAuth();
        Response::json(['saldo' => $this->walletService->getSaldo((int) $u['id_usuario'])]);
    }

    public function recargar(array $params = []): void
    {
        // el cliente se recarga a sí mismo; el administrador puede recargar a otro usuario (id_usuario)
        $u = $this->auth->needAuth();
        $targetParam = $this->param($params, 'id_usuario');
        $dest = (($u['rol'] ?? '') === Role::Administrador->value && $targetParam !== '')
            ? (int) $targetParam
            : (int) $u['id_usuario'];

        try {
            $mov = $this->walletService->recargar($dest, $this->param($params, 'monto'));
        } catch (InvalidArgumentException | RuntimeException $e) {
            Response::error($e->getMessage(), (int) $e->getCode() ?: 400);
        }

        Response::json(['saldo' => $mov['saldo'], 'message' => 'Recarga realizada']);
    }

    public function movimientos(): void
    {
        $u = $this->auth->needAuth();
        Response::json(['data' => $this->walletService->getMovimientos((int) $u['id_usuario'])]);
    }

    public function comprobante(array $params = []): void
    {
        $u = $this->auth->needAuth();
        $idPedido = (int) $this->param($params, 'id_pedido', '0');
        $isAdmin  = ($u['rol'] ?? '') === Role::Administrador->value;

        try {
            $data = $this->walletService->getComprobante($idPedido, (int) $u['id_usuario'], $isAdmin);
        } catch (RuntimeException $e) {
            Response::error($e->getMessage(), (int) $e->getCode() ?: 404);
        }

        Response::json(['data' => $data]);
    }
}

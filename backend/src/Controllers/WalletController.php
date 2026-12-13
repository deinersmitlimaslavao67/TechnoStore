<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Domain\Enum\Role;
use App\Services\AuthService;
use App\Services\WalletService;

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

    public function saldo(Request $request): void
    {
        $u = $this->auth->needAuth();
        Response::json(['saldo' => $this->walletService->getSaldo((int) $u['id_usuario'])]);
    }

    public function recargar(Request $request): void
    {
        // el cliente se recarga a sí mismo; el administrador puede recargar a otro usuario (id_usuario)
        $u = $this->auth->needAuth();
        $targetParam = $request->input('id_usuario');
        $dest = (($u['rol'] ?? '') === Role::Administrador->value && $targetParam !== '')
            ? (int) $targetParam
            : (int) $u['id_usuario'];

        $mov = $this->walletService->recargar($dest, $request->input('monto'));

        Response::json(['saldo' => $mov['saldo'], 'message' => 'Recarga realizada']);
    }

    public function movimientos(Request $request): void
    {
        $u = $this->auth->needAuth();
        Response::json(['data' => $this->walletService->getMovimientos((int) $u['id_usuario'])]);
    }

    public function comprobante(Request $request): void
    {
        $u = $this->auth->needAuth();
        $idPedido = (int) $request->input('id_pedido', '0');
        $isAdmin  = ($u['rol'] ?? '') === Role::Administrador->value;

        $data = $this->walletService->getComprobante($idPedido, (int) $u['id_usuario'], $isAdmin);

        Response::json(['data' => $data]);
    }
}

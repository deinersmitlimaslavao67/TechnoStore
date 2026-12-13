<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Services\AuthService;
use App\Http\Request\ProfileRequest;
use App\Services\UserAdminService;

/**
 * Controlador de administración de usuarios por parte del administrador.
 */
class UserAdminController
{
    public function __construct(
        private AuthService $auth,
        private UserAdminService $userAdmin
    ) {
    }

    public function listar(Request $request): void
    {
        $this->auth->needAdmin();
        Response::json(['data' => $this->userAdmin->listActive()]);
    }

    public function cambiarRol(Request $request): void
    {
        $u = $this->auth->needAdmin();
        $this->userAdmin->changeRole(
            (int) $u['id_usuario'],
            (int) $request->input('id_usuario', '0'),
            $request->input('rol')
        );
        Response::json();
    }

    public function eliminar(Request $request): void
    {
        $u = $this->auth->needAdmin();
        $this->userAdmin->deleteUser(
            (int) $u['id_usuario'],
            (int) $request->input('id_usuario', '0')
        );
        Response::json();
    }

    public function actualizar(Request $request): void
    {
        $u = $this->auth->needAdmin();
        $this->userAdmin->updateUser(
            (int) $u['id_usuario'],
            (int) $request->input('id_usuario', '0'),
            ProfileRequest::fromArray($request->all())
        );
        Response::json();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listarEliminados(): array
    {
        $this->auth->needAdmin();
        return $this->userAdmin->listDeleted();
    }

    public function restaurar(int $userId): void
    {
        $this->auth->needAdmin();
        $this->userAdmin->restoreUser($userId);
    }
}

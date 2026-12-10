<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Response;
use App\Services\AuthService;
use App\Services\ProfileRequest;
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

    private function param(array $params, string $key, string $default = ''): string
    {
        return isset($params[$key]) ? trim((string) $params[$key]) : $default;
    }

    public function listar(): void
    {
        $this->auth->needAdmin();
        Response::json(['data' => $this->userAdmin->listActive()]);
    }

    public function cambiarRol(array $params = []): void
    {
        $u = $this->auth->needAdmin();
        $this->userAdmin->changeRole(
            (int) $u['id_usuario'],
            (int) $this->param($params, 'id_usuario', '0'),
            $this->param($params, 'rol')
        );
        Response::json();
    }

    public function eliminar(array $params = []): void
    {
        $u = $this->auth->needAdmin();
        $this->userAdmin->deleteUser(
            (int) $u['id_usuario'],
            (int) $this->param($params, 'id_usuario', '0')
        );
        Response::json();
    }

    public function actualizar(array $params = []): void
    {
        $u = $this->auth->needAdmin();
        $this->userAdmin->updateUser(
            (int) $u['id_usuario'],
            (int) $this->param($params, 'id_usuario', '0'),
            ProfileRequest::fromArray($params)
        );
        Response::json();
    }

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

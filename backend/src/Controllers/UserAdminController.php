<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Domain\Enum\Role;
use App\Domain\Exception\ForbiddenException;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Models\User;
use App\Services\AuthService;

/**
 * Controlador de administración de usuarios por parte del administrador.
 */
class UserAdminController
{
    public function __construct(
        private AuthService $auth,
        private ProfileController $profileController
    ) {
    }

    private function param(array $params, string $key, string $default = ''): string
    {
        return isset($params[$key]) ? trim((string) $params[$key]) : $default;
    }

    public function listar(): void
    {
        $this->auth->needAdmin();
        Response::json(['data' => User::listActive()]);
    }

    public function cambiarRol(array $params = []): void
    {
        $u = $this->auth->needAdmin();
        $targetId = (int) $this->param($params, 'id_usuario', '0');

        if ($targetId === (int) $u['id_usuario']) {
            throw new ValidationException('No puedes cambiar tu propio rol');
        }
        $objetivo = User::findActiveRoleById($targetId);
        if (!$objetivo) {
            throw new NotFoundException('Usuario no encontrado');
        }
        if ($objetivo['rol'] !== Role::Cliente->value) {
            throw new ForbiddenException('No puedes cambiar el rol de otro administrador');
        }

        User::changeRole($targetId, $this->param($params, 'rol'));
        Response::json();
    }

    public function eliminar(array $params = []): void
    {
        $u = $this->auth->needAdmin();
        $targetId = (int) $this->param($params, 'id_usuario', '0');

        if ($targetId === (int) $u['id_usuario']) {
            throw new ValidationException('No puedes eliminar tu propia cuenta');
        }
        $objetivo = User::findActiveRoleById($targetId);
        if (!$objetivo) {
            throw new NotFoundException('Usuario no encontrado');
        }
        if ($objetivo['rol'] !== Role::Cliente->value) {
            throw new ForbiddenException('No puedes eliminar otra cuenta de administrador');
        }

        User::softDelete($targetId);
        Response::json();
    }

    public function actualizar(array $params = []): void
    {
        $this->auth->needAdmin();
        $uid = (int) $this->param($params, 'id_usuario', '0');
        $data = $this->profileController->validateProfileData($params);

        if (!User::existsActive($uid)) {
            throw new NotFoundException('Usuario no encontrado');
        }

        User::updateProfile($uid, $data);
        $current = $this->auth->currentUser();
        if ($current && $uid === (int) $current['id_usuario']) {
            Request::current()->updateUser([
                'nombre'   => $data['nombre'],
                'apellido' => $data['apellido'],
            ]);
        }
        Response::json();
    }

    public function listarEliminados(): array
    {
        $this->auth->needAdmin();
        return User::listDeleted();
    }

    public function restaurar(int $userId): void
    {
        $this->auth->needAdmin();
        if (!User::restore($userId)) {
            throw new NotFoundException('Usuario no encontrado entre los eliminados');
        }
    }
}

<?php

namespace App\Controllers;

use App\Core\Response;
use App\Domain\Enum\Role;
use App\Models\User;
use App\Services\AuthService;

/**
 * Controlador de administración de usuarios por parte del administrador.
 */
class UserAdminController
{
    private static function param(array $params, string $key, string $default = ''): string
    {
        return isset($params[$key]) ? trim((string) $params[$key]) : $default;
    }

    public static function listar(array $params = []): void
    {
        AuthService::needAdmin();
        Response::json(['data' => User::listActive()]);
    }

    public static function cambiarRol(array $params = []): void
    {
        $u = AuthService::needAdmin();
        $targetId = (int) self::param($params, 'id_usuario', '0');

        if ($targetId === (int) $u['id_usuario']) {
            Response::error('No puedes cambiar tu propio rol');
        }
        $objetivo = User::findActiveRoleById($targetId);
        if (!$objetivo) {
            Response::error('Usuario no encontrado', 404);
        }
        if ($objetivo['rol'] !== Role::Cliente->value) {
            Response::error('No puedes cambiar el rol de otro administrador', 403);
        }

        User::changeRole($targetId, self::param($params, 'rol'));
        Response::json();
    }

    public static function eliminar(array $params = []): void
    {
        $u = AuthService::needAdmin();
        $targetId = (int) self::param($params, 'id_usuario', '0');

        if ($targetId === (int) $u['id_usuario']) {
            Response::error('No puedes eliminar tu propia cuenta');
        }
        $objetivo = User::findActiveRoleById($targetId);
        if (!$objetivo) {
            Response::error('Usuario no encontrado', 404);
        }
        if ($objetivo['rol'] !== Role::Cliente->value) {
            Response::error('No puedes eliminar otra cuenta de administrador', 403);
        }

        User::softDelete($targetId);
        Response::json();
    }

    public static function actualizar(array $params = []): void
    {
        AuthService::needAdmin();
        $uid = (int) self::param($params, 'id_usuario', '0');
        $data = ProfileController::validateProfileData($params);

        if (!User::existsActive($uid)) {
            Response::error('Usuario no encontrado', 404);
        }

        User::updateProfile($uid, $data);
        $current = AuthService::currentUser();
        if ($current && $uid === (int) $current['id_usuario']) {
            $_SESSION['user']['nombre']   = $data['nombre'];
            $_SESSION['user']['apellido'] = $data['apellido'];
        }
        Response::json();
    }

    public static function listarEliminados(): array
    {
        AuthService::needAdmin();
        return User::listDeleted();
    }

    public static function restaurar(int $userId): void
    {
        AuthService::needAdmin();
        if (!User::restore($userId)) {
            Response::error('Usuario no encontrado entre los eliminados', 404);
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Domain\Entity\User;
use App\Domain\Exception\ForbiddenException;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Repository\Contract\UserRepositoryInterface;
use App\Services\AuthService;

/**
 * Controlador de administración de usuarios por parte del administrador.
 */
class UserAdminController
{
    public function __construct(
        private AuthService $auth,
        private ProfileController $profileController,
        private UserRepositoryInterface $users
    ) {
    }

    private function param(array $params, string $key, string $default = ''): string
    {
        return isset($params[$key]) ? trim((string) $params[$key]) : $default;
    }

    public function listar(): void
    {
        $this->auth->needAdmin();
        $rows = array_map(
            static fn(User $user): array => $user->toProfileArray(),
            $this->users->listActive()
        );
        Response::json(['data' => $rows]);
    }

    public function cambiarRol(array $params = []): void
    {
        $u = $this->auth->needAdmin();
        $targetId = (int) $this->param($params, 'id_usuario', '0');

        if ($targetId === (int) $u['id_usuario']) {
            throw new ValidationException('No puedes cambiar tu propio rol');
        }
        $objetivo = $this->users->findActiveById($targetId);
        if (!$objetivo) {
            throw new NotFoundException('Usuario no encontrado');
        }
        if (!$objetivo->isClient()) {
            throw new ForbiddenException('No puedes cambiar el rol de otro administrador');
        }

        $this->users->changeRole($targetId, $this->param($params, 'rol'));
        Response::json();
    }

    public function eliminar(array $params = []): void
    {
        $u = $this->auth->needAdmin();
        $targetId = (int) $this->param($params, 'id_usuario', '0');

        if ($targetId === (int) $u['id_usuario']) {
            throw new ValidationException('No puedes eliminar tu propia cuenta');
        }
        $objetivo = $this->users->findActiveById($targetId);
        if (!$objetivo) {
            throw new NotFoundException('Usuario no encontrado');
        }
        if (!$objetivo->isClient()) {
            throw new ForbiddenException('No puedes eliminar otra cuenta de administrador');
        }

        $this->users->softDelete($targetId);
        Response::json();
    }

    public function actualizar(array $params = []): void
    {
        $this->auth->needAdmin();
        $uid = (int) $this->param($params, 'id_usuario', '0');
        $data = $this->profileController->validateProfileData($params);

        if (!$this->users->existsActive($uid)) {
            throw new NotFoundException('Usuario no encontrado');
        }

        $this->users->updateProfile($uid, $data);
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
        return array_map(
            static fn(User $user): array => $user->toDeletedArray(),
            $this->users->listDeleted()
        );
    }

    public function restaurar(int $userId): void
    {
        $this->auth->needAdmin();
        if (!$this->users->restore($userId)) {
            throw new NotFoundException('Usuario no encontrado entre los eliminados');
        }
    }
}

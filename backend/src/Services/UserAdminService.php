<?php

declare(strict_types=1);

namespace App\Services;

use App\Http\Request\ProfileRequest;

use App\Core\SessionInterface;
use App\Domain\Entity\User;
use App\Domain\Exception\ForbiddenException;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Repository\Contract\UserRepositoryInterface;

/**
 * Servicio de administración de usuarios por parte del administrador.
 */
class UserAdminService implements Restorable
{
    public function __construct(
        private UserRepositoryInterface $users,
        private SessionInterface $session
    ) {
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listActive(): array
    {
        return array_map(
            static fn(User $user): array => $user->toProfileArray(),
            $this->users->listActive()
        );
    }

    public function changeRole(int $actorId, int $targetId, string $role): void
    {
        if ($targetId === $actorId) {
            throw new ValidationException('No puedes cambiar tu propio rol');
        }
        $objetivo = $this->users->findActiveById($targetId);
        if (!$objetivo) {
            throw new NotFoundException('Usuario no encontrado');
        }
        if (!$objetivo->isClient()) {
            throw new ForbiddenException('No puedes cambiar el rol de otro administrador');
        }

        $this->users->changeRole($targetId, $role);
    }

    public function deleteUser(int $actorId, int $targetId): void
    {
        if ($targetId === $actorId) {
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
    }

    public function updateUser(int $actorId, int $targetId, ProfileRequest $profile): void
    {
        if (!$this->users->existsActive($targetId)) {
            throw new NotFoundException('Usuario no encontrado');
        }

        $this->users->updateProfile($targetId, $profile->toArray());
        if ($targetId === $actorId) {
            $this->session->updateUser([
                'nombre'   => $profile->nombre,
                'apellido' => $profile->apellido,
            ]);
        }
    }

    public function trashType(): string
    {
        return 'usuario';
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listDeleted(): array
    {
        return array_map(
            static fn(User $user): array => $user->toDeletedArray(),
            $this->users->listDeleted()
        );
    }

    public function restore(int $id): void
    {
        $this->restoreUser($id);
    }

    public function restoreUser(int $userId): void
    {
        if (!$this->users->restore($userId)) {
            throw new NotFoundException('Usuario no encontrado entre los eliminados');
        }
    }
}

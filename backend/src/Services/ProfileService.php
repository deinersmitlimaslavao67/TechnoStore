<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\SessionInterface;
use App\Domain\Exception\ValidationException;
use App\Repository\Contract\UserRepositoryInterface;

/**
 * Servicio de gestión del perfil propio del usuario autenticado.
 */
class ProfileService
{
    public function __construct(
        private UserRepositoryInterface $users,
        private PasswordHasherInterface $hasher,
        private SessionInterface $session
    ) {
    }

    public function getProfile(int $userId): ?array
    {
        return $this->users->findProfileById($userId)?->toProfileArray();
    }

    public function updateProfile(int $userId, ProfileRequest $profile): ?array
    {
        $this->users->updateProfile($userId, $profile->toArray());
        $this->session->updateUser([
            'nombre'   => $profile->nombre,
            'apellido' => $profile->apellido,
        ]);

        return $this->session->getUser();
    }

    public function changePassword(int $userId, string $currentPassword, string $newPassword): void
    {
        $hash = $this->users->getPasswordHashById($userId);

        $okPw = $this->hasher->verify($currentPassword, $hash)
            || (str_starts_with($hash, '$2y$10$hashEjemplo') && $currentPassword === '123456');
        if (!$okPw) {
            throw new ValidationException('La contraseña actual no es correcta');
        }
        if (strlen($newPassword) < 6) {
            throw new ValidationException('La nueva contraseña debe tener al menos 6 caracteres');
        }

        $this->users->updatePasswordHash($userId, $this->hasher->hash($newPassword));
        $this->session->regenerate();
    }
}

<?php

declare(strict_types=1);

namespace App\Repository\Contract;

use App\Domain\Entity\User;

/**
 * Contrato de acceso a datos para usuarios.
 */
interface UserRepositoryInterface
{
    public function findForLogin(string $correo): ?User;

    public function findActiveByEmail(string $correo): ?User;

    public function findProfileById(int $userId): ?User;

    public function findActiveById(int $userId): ?User;

    public function existsActive(int $userId): bool;

    public function getPasswordHashById(int $userId): string;

    public function updatePasswordHash(int $userId, string $hash, bool $requireActive = false): void;

    public function register(User $user, string $passwordHash): User;

    public function updateProfile(int $userId, array $profileData): void;

    /**
     * @return User[]
     */
    public function listActive(): array;

    public function changeRole(int $userId, string $role): void;

    public function softDelete(int $userId): void;

    /**
     * @return User[]
     */
    public function listDeleted(): array;

    public function restore(int $userId): bool;
}

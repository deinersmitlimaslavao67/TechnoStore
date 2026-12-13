<?php

declare(strict_types=1);

namespace App\Core\Middleware;

use App\Core\SessionInterface;
use App\Domain\Entity\User;
use App\Domain\Exception\DomainException;
use App\Repository\Contract\UserRepositoryInterface;

/**
 * Revalida en cada petición autenticada que el usuario siga activo y conserva su rol vigente.
 */
final class SessionGuard
{
    public function __construct(
        private UserRepositoryInterface $users,
        private SessionInterface $session
    ) {
    }

    public function revalidate(): ?User
    {
        $sessionUser = $this->session->getUser();
        if (!is_array($sessionUser) || empty($sessionUser['id_usuario'])) {
            return null;
        }

        $activeUser = $this->users->findActiveById((int) $sessionUser['id_usuario']);
        if (!$activeUser) {
            $this->session->clear();
            return null;
        }

        if (($sessionUser['rol'] ?? '') !== $activeUser->rol->value) {
            $this->session->setUser($activeUser->toSessionArray());
        }

        return $activeUser;
    }

    public function requireActiveUser(): User
    {
        $sessionUser = $this->session->getUser();
        if (!is_array($sessionUser) || empty($sessionUser['id_usuario'])) {
            throw new DomainException('Debes iniciar sesión', 401);
        }

        $activeUser = $this->revalidate();
        if (!$activeUser) {
            throw new DomainException('Tu sesión expiró o tu cuenta fue desactivada', 401);
        }

        return $activeUser;
    }
}

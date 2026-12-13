<?php

declare(strict_types=1);

namespace App\Core\Middleware;

use App\Core\Request;
use App\Domain\Exception\ForbiddenException;

/**
 * Middleware que exige usuario activo con rol ADMINISTRADOR.
 */
final class AdminMiddleware
{
    public function __construct(private SessionGuard $sessionGuard)
    {
    }

    public function handle(Request $request): void
    {
        $user = $this->sessionGuard->requireActiveUser();
        if (!$user->isAdmin()) {
            throw new ForbiddenException('Solo para administradores');
        }
    }
}

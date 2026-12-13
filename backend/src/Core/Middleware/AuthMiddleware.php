<?php

declare(strict_types=1);

namespace App\Core\Middleware;

use App\Core\Request;

/**
 * Middleware que exige sesión autenticada y usuario activo.
 */
final class AuthMiddleware
{
    public function __construct(private SessionGuard $sessionGuard)
    {
    }

    public function handle(Request $request): void
    {
        $this->sessionGuard->requireActiveUser();
    }
}

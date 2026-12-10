<?php

declare(strict_types=1);

namespace App\Core\Middleware;

use App\Core\Request;
use App\Domain\Exception\DomainException;

/**
 * Middleware para restringir los verbos HTTP permitidos en una ruta.
 */
final class MethodGuard
{
    /**
     * @param string[] $allowedMethods
     */
    public static function assert(Request $request, array $allowedMethods): void
    {
        $method = $request->method();
        if (!in_array($method, $allowedMethods, true)) {
            throw new DomainException('Método HTTP no permitido', 405);
        }
    }
}

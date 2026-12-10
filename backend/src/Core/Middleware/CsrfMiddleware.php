<?php

declare(strict_types=1);

namespace App\Core\Middleware;

use App\Core\Request;
use App\Core\SessionInterface;
use App\Domain\Exception\ForbiddenException;

/**
 * Middleware de protección CSRF mediante token de sesión.
 */
final class CsrfMiddleware
{
    private const SESSION_KEY = '_csrf_token';
    private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    public function __construct(private SessionInterface $session)
    {
    }

    public function token(): string
    {
        $existing = $this->session->get(self::SESSION_KEY);
        if (is_string($existing) && strlen($existing) === 64) {
            return $existing;
        }

        $token = bin2hex(random_bytes(32));
        $this->session->set(self::SESSION_KEY, $token);
        return $token;
    }

    public function handle(Request $request): void
    {
        if (in_array($request->method(), self::SAFE_METHODS, true)) {
            return;
        }

        $expected = $this->session->get(self::SESSION_KEY);
        $provided = $request->header('X-CSRF-Token')
            ?? $request->body('_csrf')
            ?? $request->json('_csrf');

        if (
            !is_string($expected)
            || $expected === ''
            || !is_string($provided)
            || $provided === ''
            || !hash_equals($expected, $provided)
        ) {
            throw new ForbiddenException('Token CSRF inválido o ausente');
        }
    }
}

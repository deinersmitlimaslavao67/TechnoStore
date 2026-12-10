<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Middleware\CsrfMiddleware;
use App\Core\Request;
use App\Core\Response;

/**
 * Controlador para emisión del token CSRF de sesión.
 */
class CsrfController
{
    public function __construct(private CsrfMiddleware $csrf)
    {
    }

    public function token(Request $request): void
    {
        Response::json(['csrf_token' => $this->csrf->token()]);
    }
}

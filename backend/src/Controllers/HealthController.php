<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;

/**
 * Controlador de verificación de estado del servicio (health check).
 */
class HealthController
{
    public function check(Request $request): void
    {
        Response::json([
            'status'           => 'ok',
            'service'          => 'technostore-api',
            'php_version'      => PHP_VERSION,
            'pdo_mysql_loaded' => extension_loaded('pdo_mysql'),
            'timestamp'        => date('c'),
        ]);
    }
}

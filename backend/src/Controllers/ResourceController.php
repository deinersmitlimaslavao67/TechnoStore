<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Services\ResourcesService;

/**
 * Controlador para listar los anexos y documentos del proyecto por categoría.
 */
class ResourceController
{
    public function __construct(private ResourcesService $resources)
    {
    }

    public function listResources(?Request $request = null): void
    {
        Response::sendHeaders([
            'Cache-Control'          => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);

        Response::json(['categories' => $this->resources->collect()]);
    }
}

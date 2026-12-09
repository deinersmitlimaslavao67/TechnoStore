<?php

declare(strict_types=1);

namespace App\Controllers;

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

    public function listResources(): void
    {
        if (!headers_sent()) {
            header('Cache-Control: no-store');
            header('X-Content-Type-Options: nosniff');
        }

        Response::json(['categories' => $this->resources->collect()]);
    }
}

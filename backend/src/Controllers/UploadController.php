<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Services\Contract\ImageStorageInterface;

/**
 * Controlador administrativo para carga de imágenes (logo y banner).
 */
class UploadController
{
    public function __construct(private ImageStorageInterface $storage)
    {
    }

    public function storeImage(Request $request): void
    {
        $ruta = $this->storage->store(
            $request->file('archivo'),
            $request->input('destino', 'logo')
        );
        Response::json(['ruta' => $ruta]);
    }
}

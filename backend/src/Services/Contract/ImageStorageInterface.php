<?php

declare(strict_types=1);

namespace App\Services\Contract;

/**
 * Contrato para almacenamiento de imágenes cargadas desde administración.
 */
interface ImageStorageInterface
{
    public function store(?array $file, string $destination = 'logo'): string;
}

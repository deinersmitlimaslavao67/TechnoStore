<?php

declare(strict_types=1);

namespace App\Infrastructure\Storage;

use App\Services\Contract\ImageStorageInterface;

use InvalidArgumentException;
use RuntimeException;

/**
 * Almacenamiento local en disco de imágenes (logo y banner) subidas por administradores.
 */
class LocalImageStorage implements ImageStorageInterface
{
    private const ALLOWED_DESTINATIONS = ['logo', 'banner'];
    private const MAX_BYTES = 2 * 1024 * 1024;
    private const MIME_EXTENSIONS = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG  => 'png',
        IMAGETYPE_GIF  => 'gif',
        IMAGETYPE_WEBP => 'webp',
    ];

    public function __construct(private ?string $rootDir = null)
    {
    }

    public function store(?array $file, string $destination = 'logo'): string
    {
        if (!in_array($destination, self::ALLOWED_DESTINATIONS, true)) {
            throw new InvalidArgumentException('Destino de imagen no válido', 400);
        }
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            throw new InvalidArgumentException('Elige una imagen', 400);
        }

        $error = (int) ($file['error'] ?? UPLOAD_ERR_OK);
        $size  = (int) ($file['size'] ?? 0);
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE || $size > self::MAX_BYTES) {
            throw new InvalidArgumentException('La imagen supera el máximo de 2 MB', 400);
        }
        if ($error !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('No se pudo subir el archivo', 400);
        }

        $info = @getimagesize((string) ($file['tmp_name'] ?? ''));
        $ext  = self::MIME_EXTENSIONS[$info[2] ?? 0] ?? null;
        if (!$ext) {
            throw new InvalidArgumentException('Formato no válido: usa JPG, PNG, GIF o WEBP', 400);
        }

        $root = $this->rootDir ?? dirname(__DIR__, 4);
        $relativeDir = 'frontend/assets/img/' . $destination;
        $dir  = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativeDir);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
            throw new RuntimeException("No se pudo crear la carpeta $relativeDir (revisa permisos)", 500);
        }

        $fileName = bin2hex(random_bytes(8)) . '.' . $ext;
        if (!move_uploaded_file((string) $file['tmp_name'], $dir . DIRECTORY_SEPARATOR . $fileName)) {
            throw new RuntimeException("No se pudo guardar la imagen (revisa permisos de $relativeDir)", 500);
        }

        return "$relativeDir/$fileName";
    }
}

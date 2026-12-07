<?php

namespace App\Services;

use App\Core\Response;

/**
 * Servicio para validar y almacenar imágenes subidas por el administrador.
 */
class UploadService
{
    private const ALLOWED_DESTINATIONS = ['logo', 'banner'];
    private const MAX_BYTES = 2 * 1024 * 1024;
    private const MIME_EXTENSIONS = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG  => 'png',
        IMAGETYPE_GIF  => 'gif',
        IMAGETYPE_WEBP => 'webp',
    ];

    public static function uploadImage(?array $file, string $destino = 'logo', ?string $rootDir = null): string
    {
        if (!in_array($destino, self::ALLOWED_DESTINATIONS, true)) {
            Response::error('Destino de imagen no válido');
        }
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            Response::error('Elige una imagen');
        }
        $error = (int) ($file['error'] ?? UPLOAD_ERR_OK);
        $size  = (int) ($file['size'] ?? 0);
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE || $size > self::MAX_BYTES) {
            Response::error('La imagen supera el máximo de 2 MB');
        }
        if ($error !== UPLOAD_ERR_OK) {
            Response::error('No se pudo subir el archivo');
        }

        $info = @getimagesize((string) ($file['tmp_name'] ?? ''));
        $ext  = self::MIME_EXTENSIONS[$info[2] ?? 0] ?? null;
        if (!$ext) {
            Response::error('Formato no válido: usa JPG, PNG, GIF o WEBP');
        }

        $root = $rootDir ?? dirname(__DIR__, 3);
        $dir  = $root . DIRECTORY_SEPARATOR . $destino;
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
            Response::error("No se pudo crear la carpeta $destino (revisa permisos)", 500);
        }

        $nombreArchivo = bin2hex(random_bytes(8)) . '.' . $ext;
        if (!move_uploaded_file((string) $file['tmp_name'], $dir . DIRECTORY_SEPARATOR . $nombreArchivo)) {
            Response::error("No se pudo guardar la imagen (revisa permisos de $destino)", 500);
        }

        return "$destino/$nombreArchivo";
    }
}

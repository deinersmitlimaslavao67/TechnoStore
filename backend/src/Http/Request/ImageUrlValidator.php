<?php

declare(strict_types=1);

namespace App\Http\Request;

use App\Domain\Exception\ValidationException;

/**
 * Validador reutilizable de rutas relativas locales y URLs HTTP(S) seguras para imágenes.
 */
final class ImageUrlValidator
{
    public static function isSafeImageUrl(string $url): bool
    {
        $clean = trim($url);
        if ($clean === '') {
            return false;
        }

        return mb_strlen($clean) <= 255 && (
            preg_match('#^https?://[^\s"\'()<>\\\\]+$#i', $clean) === 1 ||
            preg_match('#^(?!/)[A-Za-z0-9_\-./%]+$#', $clean) === 1
        );
    }

    public static function validateOptional(?string $url, string $errorMessage): ?string
    {
        $clean = $url !== null ? trim($url) : '';
        if ($clean === '') {
            return null;
        }

        if (!self::isSafeImageUrl($clean)) {
            throw new ValidationException($errorMessage);
        }

        return $clean;
    }
}

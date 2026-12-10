<?php

declare(strict_types=1);

namespace App\Http\Request;

use App\Domain\Entity\StoreSettings;
use App\Domain\Exception\ValidationException;
use App\Domain\ValueObject\Email;
use InvalidArgumentException;

/**
 * Request DTO validado para guardar la personalización visual y de contacto de la tienda.
 */
final class StoreSettingsRequest
{
    public function __construct(
        public readonly string $storeName,
        public readonly string $primaryColor,
        public readonly string $secondaryColor,
        public readonly ?string $logoUrl = null,
        public readonly ?string $bannerUrl = null,
        public readonly ?string $description = null,
        public readonly ?Email $contactEmail = null,
        public readonly ?string $contactPhone = null
    ) {
    }

    public static function fromArray(array $input): self
    {
        $clean = static fn(string $key, string $default = ''): string =>
            isset($input[$key]) ? trim((string) $input[$key]) : $default;

        $storeName = $clean('nombre_tienda');
        if ($storeName === '' || mb_strlen($storeName) > 80) {
            throw new ValidationException('El nombre de la tienda es obligatorio (máx. 80 caracteres)');
        }

        $primaryColor = $clean('color_primario', '#1F4E79');
        $secondaryColor = $clean('color_secundario', '#FFF2CC');
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $primaryColor) || !preg_match('/^#[0-9a-fA-F]{6}$/', $secondaryColor)) {
            throw new ValidationException('Los colores deben tener formato #RRGGBB');
        }

        $contactPhone = $clean('telefono_contacto');
        if (mb_strlen($contactPhone) > 20) {
            throw new ValidationException('El teléfono de contacto es demasiado largo (máx. 20)');
        }

        $imgError = 'Las imágenes deben ser una ruta como img/logo.png o una URL http(s) sin espacios';
        $logoUrl = ImageUrlValidator::validateOptional($input['logo_url'] ?? null, $imgError);
        $bannerUrl = ImageUrlValidator::validateOptional($input['banner_url'] ?? null, $imgError);

        $rawMail = $clean('correo_contacto');
        $contactEmail = null;
        if ($rawMail !== '') {
            try {
                $contactEmail = Email::fromString($rawMail);
            } catch (InvalidArgumentException $e) {
                throw new ValidationException($e->getMessage(), 0, $e);
            }
        }

        $description = $clean('descripcion_tienda');

        return new self(
            storeName: $storeName,
            primaryColor: $primaryColor,
            secondaryColor: $secondaryColor,
            logoUrl: $logoUrl,
            bannerUrl: $bannerUrl,
            description: $description !== '' ? $description : null,
            contactEmail: $contactEmail,
            contactPhone: $contactPhone !== '' ? $contactPhone : null
        );
    }

    public function toEntity(int $userId, ?int $id = null): StoreSettings
    {
        return new StoreSettings(
            userId: $userId,
            storeName: $this->storeName,
            primaryColor: $this->primaryColor,
            secondaryColor: $this->secondaryColor,
            logoUrl: $this->logoUrl,
            bannerUrl: $this->bannerUrl,
            description: $this->description,
            contactEmail: $this->contactEmail,
            contactPhone: $this->contactPhone,
            id: $id
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Entity;

use App\Domain\ValueObject\Email;
use InvalidArgumentException;

/**
 * Entidad de dominio para la personalización visual y de contacto de la tienda.
 */
class StoreSettings
{
    public ?int $id;
    public int $userId;
    public string $storeName;
    public string $primaryColor;
    public string $secondaryColor;
    public ?string $logoUrl;
    public ?string $bannerUrl;
    public ?string $description;
    public ?Email $contactEmail;
    public ?string $contactPhone;

    public function __construct(
        int $userId,
        string $storeName,
        string $primaryColor,
        string $secondaryColor,
        ?string $logoUrl = null,
        ?string $bannerUrl = null,
        ?string $description = null,
        ?Email $contactEmail = null,
        ?string $contactPhone = null,
        ?int $id = null
    ) {
        $cleanName = trim($storeName);
        $cleanPrimary = trim($primaryColor);
        $cleanSecondary = trim($secondaryColor);
        $cleanLogo = $logoUrl !== null ? trim($logoUrl) : '';
        $cleanBanner = $bannerUrl !== null ? trim($bannerUrl) : '';
        $cleanDesc = $description !== null ? trim($description) : '';
        $cleanPhone = $contactPhone !== null ? trim($contactPhone) : '';

        if ($cleanName === '' || mb_strlen($cleanName) > 80) {
            throw new InvalidArgumentException('El nombre de la tienda es obligatorio (máx. 80 caracteres)', 400);
        }
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $cleanPrimary) || !preg_match('/^#[0-9a-fA-F]{6}$/', $cleanSecondary)) {
            throw new InvalidArgumentException('Los colores deben tener formato #RRGGBB', 400);
        }
        if (mb_strlen($cleanPhone) > 20) {
            throw new InvalidArgumentException('El teléfono de contacto es demasiado largo (máx. 20)', 400);
        }
        foreach ([$cleanLogo, $cleanBanner] as $img) {
            if ($img !== '' && !Product::isSafeImageUrl($img)) {
                throw new InvalidArgumentException(
                    'Las imágenes deben ser una ruta como img/logo.png o una URL http(s) sin espacios',
                    400
                );
            }
        }

        $this->id = $id;
        $this->userId = $userId;
        $this->storeName = $cleanName;
        $this->primaryColor = $cleanPrimary;
        $this->secondaryColor = $cleanSecondary;
        $this->logoUrl = $cleanLogo !== '' ? $cleanLogo : null;
        $this->bannerUrl = $cleanBanner !== '' ? $cleanBanner : null;
        $this->description = $cleanDesc !== '' ? $cleanDesc : null;
        $this->contactEmail = $contactEmail;
        $this->contactPhone = $cleanPhone !== '' ? $cleanPhone : null;
    }

    public static function fromArray(array $row): self
    {
        $rawMail = trim((string) ($row['correo_contacto'] ?? ''));

        return new self(
            userId: (int) ($row['id_usuario'] ?? 0),
            storeName: (string) ($row['nombre_tienda'] ?? ''),
            primaryColor: (string) ($row['color_primario'] ?? '#1F4E79'),
            secondaryColor: (string) ($row['color_secundario'] ?? '#FFF2CC'),
            logoUrl: isset($row['logo_url']) ? (string) $row['logo_url'] : null,
            bannerUrl: isset($row['banner_url']) ? (string) $row['banner_url'] : null,
            description: isset($row['descripcion_tienda']) ? (string) $row['descripcion_tienda'] : null,
            contactEmail: $rawMail !== '' ? Email::fromString($rawMail) : null,
            contactPhone: isset($row['telefono_contacto']) ? (string) $row['telefono_contacto'] : null,
            id: isset($row['id_personalizacion']) ? (int) $row['id_personalizacion'] : null
        );
    }
}

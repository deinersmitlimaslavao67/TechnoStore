<?php

declare(strict_types=1);

namespace App\Repository\Pdo;

use App\Domain\Entity\StoreSettings;
use App\Repository\Contract\StoreSettingsRepositoryInterface;

/**
 * Implementación PDO del repositorio de personalización de la tienda.
 */
class PdoStoreSettingsRepository extends BaseRepository implements StoreSettingsRepositoryInterface
{
    public function getPublic(): ?array
    {
        return $this->fetchOne(
            'SELECT nombre_tienda, descripcion_tienda, logo_url, banner_url, color_primario, color_secundario,
                    correo_contacto, telefono_contacto
             FROM personalizacion_tienda
             ORDER BY id_personalizacion DESC
             LIMIT 1'
        );
    }

    public function getAdmin(): ?array
    {
        return $this->fetchOne('SELECT * FROM personalizacion_tienda ORDER BY id_personalizacion DESC LIMIT 1');
    }

    public function save(StoreSettings $settings): void
    {
        /* Cada guardado crea una personalización nueva (relación 1:N con USUARIO); la tienda aplica la más reciente */
        $this->execute(
            'INSERT INTO personalizacion_tienda (nombre_tienda, logo_url, color_primario, color_secundario, banner_url,
                descripcion_tienda, correo_contacto, telefono_contacto, id_usuario)
             VALUES (?,?,?,?,?,?,?,?,?)',
            [
                $settings->storeName,
                $settings->logoUrl,
                $settings->primaryColor,
                $settings->secondaryColor,
                $settings->bannerUrl,
                $settings->description,
                $settings->contactEmail?->value,
                $settings->contactPhone,
                $settings->userId,
            ]
        );
    }
}

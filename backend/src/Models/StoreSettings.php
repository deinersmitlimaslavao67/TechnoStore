<?php

namespace App\Models;

use App\Domain\Entity\StoreSettings as StoreSettingsEntity;
use PDO;

class StoreSettings
{
    public function __construct(private PDO $db)
    {
    }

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

    public function save(array $data, int $userId): void
    {
        $entity = StoreSettingsEntity::fromArray($data + ['id_usuario' => $userId]);

        /* Cada guardado crea una personalización nueva (relación 1:N con USUARIO); la tienda aplica la más reciente */
        $st = $this->db->prepare(
            'INSERT INTO personalizacion_tienda (nombre_tienda, logo_url, color_primario, color_secundario, banner_url,
                descripcion_tienda, correo_contacto, telefono_contacto, id_usuario)
             VALUES (?,?,?,?,?,?,?,?,?)'
        );
        $st->execute([
            $entity->storeName,
            $entity->logoUrl,
            $entity->primaryColor,
            $entity->secondaryColor,
            $entity->bannerUrl,
            $entity->description,
            $entity->contactEmail?->value,
            $entity->contactPhone,
            $entity->userId,
        ]);
        $st->closeCursor();
    }

    private function fetchOne(string $sql, array $params = []): ?array
    {
        $st = $this->db->prepare($sql);
        $st->execute($params);
        $rows = $st->columnCount() ? $st->fetchAll() : [];
        $st->closeCursor();
        return $rows[0] ?? null;
    }
}

<?php

namespace App\Models;

use InvalidArgumentException;
use PDO;
<<<<<<< HEAD
=======
use RuntimeException;
>>>>>>> ac77e2f4613a9f9e065796649c8536bea5ad63ee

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
        $clean = static fn(string $key): string => isset($data[$key]) ? trim((string)$data[$key]) : '';

        $nom = $clean('nombre_tienda');
        $c1 = $clean('color_primario');
        $c2 = $clean('color_secundario');
        $mail = $clean('correo_contacto');
        $tel = $clean('telefono_contacto');
        $logo = $clean('logo_url');
        $ban = $clean('banner_url');
        $desc = $clean('descripcion_tienda');

        if ($nom === '' || mb_strlen($nom) > 80) {
            throw new InvalidArgumentException('El nombre de la tienda es obligatorio (máx. 80 caracteres)', 400);
        }
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $c1) || !preg_match('/^#[0-9a-fA-F]{6}$/', $c2)) {
            throw new InvalidArgumentException('Los colores deben tener formato #RRGGBB', 400);
        }
        if ($mail !== '' && (!filter_var($mail, FILTER_VALIDATE_EMAIL) || mb_strlen($mail) > 120)) {
            throw new InvalidArgumentException('Correo de contacto no válido', 400);
        }
        if (mb_strlen($tel) > 20) {
            throw new InvalidArgumentException('El teléfono de contacto es demasiado largo (máx. 20)', 400);
        }
        foreach ([$logo, $ban] as $img) {
            if ($img !== '' && !Product::isSafeImageUrl($img)) {
                throw new InvalidArgumentException(
                    'Las imágenes deben ser una ruta como img/logo.png o una URL http(s) sin espacios',
                    400
                );
            }
        }

        /* Cada guardado crea una personalización nueva (relación 1:N con USUARIO); la tienda aplica la más reciente */
        $st = $this->db->prepare(
            'INSERT INTO personalizacion_tienda (nombre_tienda, logo_url, color_primario, color_secundario, banner_url,
                descripcion_tienda, correo_contacto, telefono_contacto, id_usuario)
             VALUES (?,?,?,?,?,?,?,?,?)'
        );
        $st->execute([
            $nom,
            $logo ?: null,
            $c1,
            $c2,
            $ban ?: null,
            $desc ?: null,
            $mail ?: null,
            $tel ?: null,
            $userId,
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

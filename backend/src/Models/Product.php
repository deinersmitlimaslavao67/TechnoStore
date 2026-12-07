<?php

namespace App\Models;

use InvalidArgumentException;
use PDO;
use RuntimeException;

class Product
{
    public function __construct(private PDO $db)
    {
    }

    public static function isSafeImageUrl(string $url): bool
    {
        return mb_strlen($url) <= 255 && (
            preg_match('#^https?://[^\s"\'()<>\\\\]+$#i', $url) === 1 ||
            preg_match('#^(?!/)[A-Za-z0-9_\-./%]+$#', $url) === 1
        );
    }

    public function getCatalog(): array
    {
        return $this->fetchAll(
            'SELECT p.id_producto, p.nombre, p.marca, c.nombre AS categoria,
                    p.precio, p.stock, p.imagen_url, p.destacado
             FROM producto p
             JOIN categoria c ON c.id_categoria = p.id_categoria
             WHERE p.activo = TRUE AND c.activa = TRUE
             ORDER BY p.destacado DESC, c.nombre, p.nombre'
        );
    }

    public function getCatalogView(): array
    {
        return $this->fetchAll(
            'SELECT p.id_producto, p.nombre, p.marca, p.descripcion, p.especificaciones,
                    p.precio, p.stock, p.imagen_url, p.destacado,
                    c.id_categoria, c.nombre AS categoria
             FROM producto p
             JOIN categoria c ON c.id_categoria = p.id_categoria
             WHERE p.activo = TRUE AND c.activa = TRUE
             ORDER BY c.nombre, p.nombre'
        );
    }

    public function getFeatured(): array
    {
        return $this->fetchAll(
            'SELECT p.id_producto, p.nombre, p.marca, p.precio, p.imagen_url, c.nombre AS categoria
             FROM producto p
             JOIN categoria c ON c.id_categoria = p.id_categoria
             WHERE p.activo = TRUE AND c.activa = TRUE AND p.destacado = TRUE
             ORDER BY c.nombre, p.nombre'
        );
    }

    public function search(string $query): array
    {
        $pattern = '%' . trim($query) . '%';
        return $this->fetchAll(
            'SELECT p.id_producto, p.nombre, p.marca, c.nombre AS categoria,
                    p.precio, p.stock, p.imagen_url, p.destacado
             FROM producto p
             JOIN categoria c ON c.id_categoria = p.id_categoria
             WHERE p.activo = TRUE AND c.activa = TRUE
               AND (p.nombre LIKE ? OR p.marca LIKE ?)
             ORDER BY p.nombre',
            [$pattern, $pattern]
        );
    }

    public function findPublicById(int $id): ?array
    {
        return $this->fetchOne(
            'SELECT p.id_producto, p.nombre, p.marca, p.descripcion, p.especificaciones,
                    p.precio, p.stock, p.imagen_url, p.destacado,
                    c.id_categoria, c.nombre AS categoria
             FROM producto p
             JOIN categoria c ON c.id_categoria = p.id_categoria
             WHERE p.id_producto = ? AND p.activo = TRUE AND c.activa = TRUE',
            [$id]
        );
    }

    public function listAdmin(): array
    {
        return $this->fetchAll('CALL sp_admin_listar_productos()');
    }

    public function findAdminById(int $id): ?array
    {
        return $this->fetchOne('CALL sp_obtener_producto(?)', [$id]);
    }

    public function create(array $data): void
    {
        $params = $this->validatePayload($data);
        $this->execute('CALL sp_crear_producto(?,?,?,?,?,?,?,?,?)', $params);
    }

    public function update(int $id, array $data): void
    {
        $params = $this->validatePayload($data);
        $this->execute('CALL sp_actualizar_producto(?,?,?,?,?,?,?,?,?,?)', array_merge([$id], $params));
    }

    public function softDelete(int $id): void
    {
        $this->execute('CALL sp_eliminar_producto(?)', [$id]);
    }

    public function updateStock(string $productName, int $newStock): void
    {
        $this->execute('CALL sp_actualizar_stock(?,?)', [trim($productName), $newStock]);
    }

    public function listDeleted(): array
    {
        return $this->fetchAll(
            'SELECT p.id_producto, p.id_categoria, p.nombre, p.marca, c.nombre AS categoria,
                    c.activa AS cat_activa, p.precio, p.stock, p.imagen_url
             FROM producto p
             JOIN categoria c ON c.id_categoria = p.id_categoria
             WHERE p.activo = FALSE
             ORDER BY p.nombre'
        );
    }

    public function restore(int $id): void
    {
        $row = $this->fetchOne(
            'SELECT c.activa
             FROM producto p
             JOIN categoria c ON c.id_categoria = p.id_categoria
             WHERE p.id_producto = ? AND p.activo = FALSE',
            [$id]
        );
        if (!$row) {
            throw new RuntimeException('Producto no encontrado entre los eliminados', 404);
        }
        if (!(int)$row['activa']) {
            throw new RuntimeException('Primero restaura la categoría de este producto', 400);
        }
        $this->execute('UPDATE producto SET activo = TRUE WHERE id_producto = ?', [$id]);
    }

    private function validatePayload(array $data): array
    {
        $clean = static fn(string $key, string $default = ''): string =>
            isset($data[$key]) ? trim((string)$data[$key]) : $default;

        $nombre = $clean('nombre');
        $precio = $clean('precio', '0');
        $stock = (int)$clean('stock');
        $imagenUrl = $clean('imagen_url');

        if ($nombre === '' || (float)$precio < 0 || $stock < 0) {
            throw new InvalidArgumentException('Revisa nombre, precio y stock', 400);
        }
        if ($imagenUrl !== '' && !self::isSafeImageUrl($imagenUrl)) {
            throw new InvalidArgumentException(
                'La imagen debe ser una ruta como img/foto.jpg o una URL http(s) sin espacios',
                400
            );
        }

        return [
            (int)$clean('id_categoria'),
            $nombre,
            $clean('marca') ?: null,
            $clean('descripcion') ?: null,
            $clean('especificaciones') ?: null,
            $precio,
            $stock,
            $imagenUrl ?: null,
            $clean('destacado') ? 1 : 0,
        ];
    }

    private function fetchAll(string $sql, array $params = []): array
    {
        $st = $this->db->prepare($sql);
        $st->execute($params);
        $rows = $st->columnCount() ? $st->fetchAll() : [];
        $st->closeCursor();
        return $rows;
    }

    private function fetchOne(string $sql, array $params = []): ?array
    {
        $rows = $this->fetchAll($sql, $params);
        return $rows[0] ?? null;
    }

    private function execute(string $sql, array $params = []): void
    {
        $st = $this->db->prepare($sql);
        $st->execute($params);
        $st->closeCursor();
    }
}

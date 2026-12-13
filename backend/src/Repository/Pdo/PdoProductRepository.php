<?php

declare(strict_types=1);

namespace App\Repository\Pdo;

use App\Domain\Entity\Product;
use App\Repository\Contract\ProductRepositoryInterface;

/**
 * Implementación PDO del repositorio de productos.
 */
class PdoProductRepository extends BaseRepository implements ProductRepositoryInterface
{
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

    public function create(Product $product): void
    {
        $this->execute(
            'CALL sp_crear_producto(?,?,?,?,?,?,?,?,?)',
            $this->toStoredProcedureParams($product)
        );
    }

    public function update(int $id, Product $product): void
    {
        $this->execute(
            'CALL sp_actualizar_producto(?,?,?,?,?,?,?,?,?,?)',
            array_merge([$id], $this->toStoredProcedureParams($product))
        );
    }

    public function softDelete(int $id): void
    {
        $this->execute('CALL sp_eliminar_producto(?)', [$id]);
    }

    public function updateStock(int $productId, int $newStock): void
    {
        $this->execute(
            'UPDATE producto SET stock = ? WHERE id_producto = ?',
            [$newStock, $productId]
        );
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

    public function findDeletedCategoryStatus(int $id): ?array
    {
        return $this->fetchOne(
            'SELECT c.activa
             FROM producto p
             JOIN categoria c ON c.id_categoria = p.id_categoria
             WHERE p.id_producto = ? AND p.activo = FALSE',
            [$id]
        );
    }

    public function restore(int $id): void
    {
        $this->execute('UPDATE producto SET activo = TRUE WHERE id_producto = ?', [$id]);
    }

    /**
     * @return array<int, mixed>
     */
    private function toStoredProcedureParams(Product $product): array
    {
        return [
            $product->categoryId,
            $product->name,
            $product->brand,
            $product->description,
            $product->specifications,
            number_format($product->price->amount, 2, '.', ''),
            $product->stock,
            $product->imageUrl,
            $product->featured ? 1 : 0,
        ];
    }
}

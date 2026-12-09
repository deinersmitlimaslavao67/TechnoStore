<?php

declare(strict_types=1);

namespace App\Repository\Pdo;

use App\Domain\Entity\Category;
use App\Repository\Contract\CategoryRepositoryInterface;

/**
 * Implementación PDO del repositorio de categorías.
 */
class PdoCategoryRepository extends BaseRepository implements CategoryRepositoryInterface
{
    public function listActive(): array
    {
        return $this->fetchAll('CALL sp_listar_categorias()');
    }

    public function create(Category $category): void
    {
        $this->execute('CALL sp_crear_categoria(?,?)', [$category->name, $category->description]);
    }

    public function update(int $id, Category $category): void
    {
        $this->execute('CALL sp_actualizar_categoria(?,?,?)', [$id, $category->name, $category->description]);
    }

    public function softDelete(int $id): void
    {
        $this->execute('CALL sp_eliminar_categoria(?)', [$id]);
    }

    public function listDeleted(): array
    {
        return $this->fetchAll(
            'SELECT id_categoria, nombre, descripcion FROM categoria WHERE activa = FALSE ORDER BY nombre'
        );
    }

    public function existsDeleted(int $id): bool
    {
        return $this->fetchOne(
            'SELECT 1 FROM categoria WHERE id_categoria = ? AND activa = FALSE',
            [$id]
        ) !== null;
    }

    public function restore(int $id): void
    {
        $this->execute('UPDATE categoria SET activa = TRUE WHERE id_categoria = ?', [$id]);
    }
}

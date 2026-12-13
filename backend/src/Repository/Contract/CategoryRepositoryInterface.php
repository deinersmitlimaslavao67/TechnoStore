<?php

declare(strict_types=1);

namespace App\Repository\Contract;

use App\Domain\Entity\Category;

/**
 * Contrato de acceso a datos para categorías de productos.
 */
interface CategoryRepositoryInterface
{
    public function listActive(): array;

    public function create(Category $category): void;

    public function update(int $id, Category $category): void;

    public function softDelete(int $id): void;

    public function listDeleted(): array;

    public function existsDeleted(int $id): bool;

    public function restore(int $id): void;
}

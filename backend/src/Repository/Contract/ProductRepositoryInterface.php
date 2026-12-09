<?php

declare(strict_types=1);

namespace App\Repository\Contract;

use App\Domain\Entity\Product;

/**
 * Contrato de acceso a datos para productos del catálogo y administración.
 */
interface ProductRepositoryInterface
{
    public function getCatalog(): array;

    public function getCatalogView(): array;

    public function getFeatured(): array;

    public function search(string $query): array;

    public function findPublicById(int $id): ?array;

    public function listAdmin(): array;

    public function findAdminById(int $id): ?array;

    public function create(Product $product): void;

    public function update(int $id, Product $product): void;

    public function softDelete(int $id): void;

    public function updateStock(string $productName, int $newStock): void;

    public function listDeleted(): array;

    public function findDeletedCategoryStatus(int $id): ?array;

    public function restore(int $id): void;
}

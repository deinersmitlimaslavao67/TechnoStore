<?php

declare(strict_types=1);

namespace App\Services;

use App\Http\Request\ProductRequest;

use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Repository\Contract\ProductRepositoryInterface;

/**
 * Servicio de aplicación para catálogo público, gestión de productos y su papelera.
 */
class ProductService implements Restorable
{
    public function __construct(private ProductRepositoryInterface $products)
    {
    }

    public function getCatalog(): array
    {
        return $this->products->getCatalog();
    }

    public function getCatalogView(): array
    {
        return $this->products->getCatalogView();
    }

    public function getFeatured(): array
    {
        return $this->products->getFeatured();
    }

    public function search(string $query): array
    {
        return $this->products->search($query);
    }

    public function getPublicDetail(int $productId): array
    {
        $product = $this->products->findPublicById($productId);
        if (!$product) {
            throw new NotFoundException('Este producto ya no está disponible');
        }

        return $product;
    }

    public function listAdmin(): array
    {
        return $this->products->listAdmin();
    }

    public function getAdminProduct(int $productId): ?array
    {
        return $this->products->findAdminById($productId);
    }

    public function create(ProductRequest $request): void
    {
        $this->products->create($request->toEntity());
    }

    public function update(int $id, ProductRequest $request): void
    {
        if ($id <= 0) {
            throw new ValidationException('Producto no válido');
        }

        $this->products->update($id, $request->toEntity($id));
    }

    public function delete(int $productId): void
    {
        if ($productId <= 0) {
            throw new ValidationException('Producto no válido');
        }

        $this->products->softDelete($productId);
    }

    public function updateStock(int $productId, int $newStock): void
    {
        if ($productId <= 0) {
            throw new ValidationException('Producto no válido');
        }
        if ($newStock < 0) {
            throw new ValidationException('El stock no puede ser negativo');
        }
        if ($this->products->findAdminById($productId) === null) {
            throw new NotFoundException('El producto no existe');
        }

        $this->products->updateStock($productId, $newStock);
    }

    public function trashType(): string
    {
        return 'producto';
    }

    public function listDeleted(): array
    {
        return $this->products->listDeleted();
    }

    public function restore(int $id): void
    {
        $row = $this->products->findDeletedCategoryStatus($id);
        if (!$row) {
            throw new NotFoundException('Producto no encontrado entre los eliminados');
        }
        if (!(int) $row['activa']) {
            throw new ValidationException('Primero restaura la categoría de este producto');
        }

        $this->products->restore($id);
    }
}

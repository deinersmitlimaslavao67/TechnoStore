<?php

namespace App\Controllers;

use App\Core\Response;
use App\Domain\Entity\Product;
use App\Domain\ValueObject\Money;
use App\Repository\Contract\ProductRepositoryInterface;
use App\Services\AuthService;
use InvalidArgumentException;
use RuntimeException;

class ProductAdminController
{
    public function __construct(
        private ProductRepositoryInterface $products,
        private AuthService $auth
    ) {
    }

    public function listAdmin(): void
    {
        $this->auth->needAdmin();
        Response::json(['data' => $this->products->listAdmin()]);
    }

    public function getProduct(int $productId): void
    {
        $this->auth->needAdmin();
        Response::json(['data' => $this->products->findAdminById($productId)]);
    }

    public function create(array $input): void
    {
        $this->auth->needAdmin();
        try {
            $product = $this->buildProductEntity($input);
            $this->products->create($product);
        } catch (InvalidArgumentException | RuntimeException $e) {
            Response::error($e->getMessage(), (int) $e->getCode() ?: 400);
        }
        Response::json();
    }

    public function update(array $input): void
    {
        $this->auth->needAdmin();
        try {
            $id = (int) ($input['id_producto'] ?? 0);
            $product = $this->buildProductEntity($input, $id);
            $this->products->update($id, $product);
        } catch (InvalidArgumentException | RuntimeException $e) {
            Response::error($e->getMessage(), (int) $e->getCode() ?: 400);
        }
        Response::json();
    }

    public function delete(int $productId): void
    {
        $this->auth->needAdmin();
        $this->products->softDelete($productId);
        Response::json();
    }

    public function updateStock(string $productName, int $newStock): void
    {
        $this->auth->needAdmin();
        $this->products->updateStock($productName, $newStock);
        Response::json();
    }

    public function listDeleted(): void
    {
        $this->auth->needAdmin();
        Response::json(['data' => $this->products->listDeleted()]);
    }

    public function restore(int $productId): void
    {
        $this->auth->needAdmin();
        $row = $this->products->findDeletedCategoryStatus($productId);
        if (!$row) {
            Response::error('Producto no encontrado entre los eliminados', 404);
        }
        if (!(int) $row['activa']) {
            Response::error('Primero restaura la categoría de este producto', 400);
        }
        $this->products->restore($productId);
        Response::json();
    }

    private function buildProductEntity(array $input, ?int $id = null): Product
    {
        $clean = static fn(string $key, string $default = ''): string =>
            isset($input[$key]) ? trim((string) $input[$key]) : $default;

        $precio = (float) $clean('precio', '0');
        $stock = (int) $clean('stock');
        if ($precio < 0) {
            throw new InvalidArgumentException('Revisa nombre, precio y stock', 400);
        }

        return new Product(
            categoryId: (int) $clean('id_categoria'),
            name: $clean('nombre'),
            price: Money::fromFloat($precio),
            stock: $stock,
            brand: $clean('marca') ?: null,
            description: $clean('descripcion') ?: null,
            specifications: $clean('especificaciones') ?: null,
            imageUrl: $clean('imagen_url') ?: null,
            featured: (bool) $clean('destacado'),
            id: $id
        );
    }
}

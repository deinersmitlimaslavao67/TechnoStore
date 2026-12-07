<?php

namespace App\Controllers;

use App\Core\Response;
use App\Models\Product;
use App\Services\AuthService;
use InvalidArgumentException;
use RuntimeException;

class ProductAdminController
{
    public function __construct(private Product $products)
    {
    }

<<<<<<< HEAD
    public function listAdmin(): never
=======
    public function listAdmin(): void
>>>>>>> ac77e2f4613a9f9e065796649c8536bea5ad63ee
    {
        AuthService::needAdmin();
        Response::json(['data' => $this->products->listAdmin()]);
    }

<<<<<<< HEAD
    public function getProduct(int $productId): never
=======
    public function getProduct(int $productId): void
>>>>>>> ac77e2f4613a9f9e065796649c8536bea5ad63ee
    {
        AuthService::needAdmin();
        Response::json(['data' => $this->products->findAdminById($productId)]);
    }

<<<<<<< HEAD
    public function create(array $input): never
=======
    public function create(array $input): void
>>>>>>> ac77e2f4613a9f9e065796649c8536bea5ad63ee
    {
        AuthService::needAdmin();
        try {
            $this->products->create($input);
        } catch (InvalidArgumentException | RuntimeException $e) {
            Response::error($e->getMessage(), $e->getCode() ?: 400);
        }
        Response::json();
    }

<<<<<<< HEAD
    public function update(array $input): never
=======
    public function update(array $input): void
>>>>>>> ac77e2f4613a9f9e065796649c8536bea5ad63ee
    {
        AuthService::needAdmin();
        try {
            $this->products->update((int)($input['id_producto'] ?? 0), $input);
        } catch (InvalidArgumentException | RuntimeException $e) {
            Response::error($e->getMessage(), $e->getCode() ?: 400);
        }
        Response::json();
    }

<<<<<<< HEAD
    public function delete(int $productId): never
=======
    public function delete(int $productId): void
>>>>>>> ac77e2f4613a9f9e065796649c8536bea5ad63ee
    {
        AuthService::needAdmin();
        $this->products->softDelete($productId);
        Response::json();
    }

<<<<<<< HEAD
    public function updateStock(string $productName, int $newStock): never
=======
    public function updateStock(string $productName, int $newStock): void
>>>>>>> ac77e2f4613a9f9e065796649c8536bea5ad63ee
    {
        AuthService::needAdmin();
        $this->products->updateStock($productName, $newStock);
        Response::json();
    }

<<<<<<< HEAD
    public function listDeleted(): never
=======
    public function listDeleted(): void
>>>>>>> ac77e2f4613a9f9e065796649c8536bea5ad63ee
    {
        AuthService::needAdmin();
        Response::json(['data' => $this->products->listDeleted()]);
    }

<<<<<<< HEAD
    public function restore(int $productId): never
=======
    public function restore(int $productId): void
>>>>>>> ac77e2f4613a9f9e065796649c8536bea5ad63ee
    {
        AuthService::needAdmin();
        try {
            $this->products->restore($productId);
        } catch (RuntimeException $e) {
            Response::error($e->getMessage(), $e->getCode() ?: 400);
        }
        Response::json();
    }
}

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

    public function listAdmin(): void
    {
        AuthService::needAdmin();
        Response::json(['data' => $this->products->listAdmin()]);
    }

    public function getProduct(int $productId): void
    {
        AuthService::needAdmin();
        Response::json(['data' => $this->products->findAdminById($productId)]);
    }

    public function create(array $input): void
    {
        AuthService::needAdmin();
        try {
            $this->products->create($input);
        } catch (InvalidArgumentException | RuntimeException $e) {
            Response::error($e->getMessage(), (int)$e->getCode() ?: 400);
        }
        Response::json();
    }

    public function update(array $input): void
    {
        AuthService::needAdmin();
        try {
            $this->products->update((int)($input['id_producto'] ?? 0), $input);
        } catch (InvalidArgumentException | RuntimeException $e) {
            Response::error($e->getMessage(), (int)$e->getCode() ?: 400);
        }
        Response::json();
    }

    public function delete(int $productId): void
    {
        AuthService::needAdmin();
        $this->products->softDelete($productId);
        Response::json();
    }

    public function updateStock(string $productName, int $newStock): void
    {
        AuthService::needAdmin();
        $this->products->updateStock($productName, $newStock);
        Response::json();
    }

    public function listDeleted(): void
    {
        AuthService::needAdmin();
        Response::json(['data' => $this->products->listDeleted()]);
    }

    public function restore(int $productId): void
    {
        AuthService::needAdmin();
        try {
            $this->products->restore($productId);
        } catch (RuntimeException $e) {
            Response::error($e->getMessage(), (int)$e->getCode() ?: 400);
        }
        Response::json();
    }
}

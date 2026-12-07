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

    public function listAdmin(): never
    {
        AuthService::needAdmin();
        Response::json(['data' => $this->products->listAdmin()]);
    }

    public function getProduct(int $productId): never
    {
        AuthService::needAdmin();
        Response::json(['data' => $this->products->findAdminById($productId)]);
    }

    public function create(array $input): never
    {
        AuthService::needAdmin();
        try {
            $this->products->create($input);
        } catch (InvalidArgumentException | RuntimeException $e) {
            Response::error($e->getMessage(), $e->getCode() ?: 400);
        }
        Response::json();
    }

    public function update(array $input): never
    {
        AuthService::needAdmin();
        try {
            $this->products->update((int)($input['id_producto'] ?? 0), $input);
        } catch (InvalidArgumentException | RuntimeException $e) {
            Response::error($e->getMessage(), $e->getCode() ?: 400);
        }
        Response::json();
    }

    public function delete(int $productId): never
    {
        AuthService::needAdmin();
        $this->products->softDelete($productId);
        Response::json();
    }

    public function updateStock(string $productName, int $newStock): never
    {
        AuthService::needAdmin();
        $this->products->updateStock($productName, $newStock);
        Response::json();
    }

    public function listDeleted(): never
    {
        AuthService::needAdmin();
        Response::json(['data' => $this->products->listDeleted()]);
    }

    public function restore(int $productId): never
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

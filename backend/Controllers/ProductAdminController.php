<?php

class ProductAdminController
{
    public function __construct(private Product $products)
    {
    }

    public function listAdmin(): void
    {
        needAdmin();
        out(['data' => $this->products->listAdmin()]);
    }

    public function getProduct(int $productId): void
    {
        needAdmin();
        out(['data' => $this->products->findAdminById($productId)]);
    }

    public function create(array $input): void
    {
        needAdmin();
        try {
            $this->products->create($input);
        } catch (InvalidArgumentException | RuntimeException $e) {
            fail($e->getMessage(), $e->getCode() ?: 400);
        }
        out();
    }

    public function update(array $input): void
    {
        needAdmin();
        try {
            $this->products->update((int)($input['id_producto'] ?? 0), $input);
        } catch (InvalidArgumentException | RuntimeException $e) {
            fail($e->getMessage(), $e->getCode() ?: 400);
        }
        out();
    }

    public function delete(int $productId): void
    {
        needAdmin();
        $this->products->softDelete($productId);
        out();
    }

    public function updateStock(string $productName, int $newStock): void
    {
        needAdmin();
        $this->products->updateStock($productName, $newStock);
        out();
    }

    public function listDeleted(): void
    {
        needAdmin();
        out(['data' => $this->products->listDeleted()]);
    }

    public function restore(int $productId): void
    {
        needAdmin();
        try {
            $this->products->restore($productId);
        } catch (RuntimeException $e) {
            fail($e->getMessage(), $e->getCode() ?: 400);
        }
        out();
    }
}

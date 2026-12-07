<?php

class CatalogController
{
    public function __construct(
        private Product $products,
        private Category $categories
    ) {
    }

    public function listCatalog(): void
    {
        out(['data' => $this->products->getCatalog()]);
    }

    public function getCatalogView(): void
    {
        out(['data' => $this->products->getCatalogView()]);
    }

    public function getFeatured(): void
    {
        out(['data' => $this->products->getFeatured()]);
    }

    public function searchProducts(string $query): void
    {
        out(['data' => $this->products->search($query)]);
    }

    public function getProductDetail(int $productId): void
    {
        $product = $this->products->findPublicById($productId);
        if (!$product) {
            fail('Este producto ya no está disponible', 404);
        }
        out(['data' => $product]);
    }

    public function listCategories(): void
    {
        out(['data' => $this->categories->listActive()]);
    }
}

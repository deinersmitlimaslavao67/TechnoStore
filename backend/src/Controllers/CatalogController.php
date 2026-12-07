<?php

namespace App\Controllers;

use App\Core\Response;
use App\Models\Category;
use App\Models\Product;

class CatalogController
{
    public function __construct(
        private Product $products,
        private Category $categories
    ) {
    }

    public function listCatalog(): void
    {
        Response::json(['data' => $this->products->getCatalog()]);
    }

    public function getCatalogView(): void
    {
        Response::json(['data' => $this->products->getCatalogView()]);
    }

    public function getFeatured(): void
    {
        Response::json(['data' => $this->products->getFeatured()]);
    }

    public function searchProducts(string $query): void
    {
        Response::json(['data' => $this->products->search($query)]);
    }

    public function getProductDetail(int $productId): void
    {
        $product = $this->products->findPublicById($productId);
        if (!$product) {
            Response::error('Este producto ya no está disponible', 404);
        }
        Response::json(['data' => $product]);
    }

    public function listCategories(): void
    {
        Response::json(['data' => $this->categories->listActive()]);
    }
}

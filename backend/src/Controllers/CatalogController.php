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

<<<<<<< HEAD
    public function listCatalog(): never
=======
    public function listCatalog(): void
>>>>>>> ac77e2f4613a9f9e065796649c8536bea5ad63ee
    {
        Response::json(['data' => $this->products->getCatalog()]);
    }

<<<<<<< HEAD
    public function getCatalogView(): never
=======
    public function getCatalogView(): void
>>>>>>> ac77e2f4613a9f9e065796649c8536bea5ad63ee
    {
        Response::json(['data' => $this->products->getCatalogView()]);
    }

<<<<<<< HEAD
    public function getFeatured(): never
=======
    public function getFeatured(): void
>>>>>>> ac77e2f4613a9f9e065796649c8536bea5ad63ee
    {
        Response::json(['data' => $this->products->getFeatured()]);
    }

<<<<<<< HEAD
    public function searchProducts(string $query): never
=======
    public function searchProducts(string $query): void
>>>>>>> ac77e2f4613a9f9e065796649c8536bea5ad63ee
    {
        Response::json(['data' => $this->products->search($query)]);
    }

<<<<<<< HEAD
    public function getProductDetail(int $productId): never
=======
    public function getProductDetail(int $productId): void
>>>>>>> ac77e2f4613a9f9e065796649c8536bea5ad63ee
    {
        $product = $this->products->findPublicById($productId);
        if (!$product) {
            Response::error('Este producto ya no está disponible', 404);
        }
        Response::json(['data' => $product]);
    }

<<<<<<< HEAD
    public function listCategories(): never
=======
    public function listCategories(): void
>>>>>>> ac77e2f4613a9f9e065796649c8536bea5ad63ee
    {
        Response::json(['data' => $this->categories->listActive()]);
    }
}

<?php

namespace App\Controllers;

use App\Core\Response;
use App\Domain\Exception\NotFoundException;
use App\Repository\Contract\CategoryRepositoryInterface;
use App\Repository\Contract\ProductRepositoryInterface;

class CatalogController
{
    public function __construct(
        private ProductRepositoryInterface $products,
        private CategoryRepositoryInterface $categories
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
            throw new NotFoundException('Este producto ya no está disponible');
        }
        Response::json(['data' => $product]);
    }

    public function listCategories(): void
    {
        Response::json(['data' => $this->categories->listActive()]);
    }
}

<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Services\CategoryService;
use App\Services\ProductService;

class CatalogController
{
    public function __construct(
        private ProductService $products,
        private CategoryService $categories
    ) {
    }

    public function listCatalog(?Request $request = null): void
    {
        Response::json(['data' => $this->products->getCatalog()]);
    }

    public function getCatalogView(?Request $request = null): void
    {
        Response::json(['data' => $this->products->getCatalogView()]);
    }

    public function getFeatured(?Request $request = null): void
    {
        Response::json(['data' => $this->products->getFeatured()]);
    }

    public function searchProducts(Request $request): void
    {
        Response::json(['data' => $this->products->search($request->input('q'))]);
    }

    public function getProductDetail(Request $request): void
    {
        $product = $this->products->getPublicDetail((int) $request->input('id_producto', '0'));
        Response::json(['data' => $product]);
    }

    public function listCategories(?Request $request = null): void
    {
        Response::json(['data' => $this->categories->listActive()]);
    }
}

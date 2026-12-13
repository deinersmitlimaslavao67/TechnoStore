<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Services\AuthService;
use App\Http\Request\ProductRequest;
use App\Services\ProductService;

class ProductAdminController
{
    public function __construct(
        private ProductService $products,
        private AuthService $auth
    ) {
    }

    public function listAdmin(?Request $request = null): void
    {
        $this->auth->needAdmin();
        Response::json(['data' => $this->products->listAdmin()]);
    }

    public function getProduct(Request $request): void
    {
        $this->auth->needAdmin();
        $productId = (int) $request->input('id_producto', '0');
        Response::json(['data' => $this->products->getAdminProduct($productId)]);
    }

    public function create(Request $request): void
    {
        $this->auth->needAdmin();
        $this->products->create(ProductRequest::fromArray($request->all()));
        Response::json();
    }

    public function update(Request $request): void
    {
        $this->auth->needAdmin();
        $id = (int) $request->input('id_producto', '0');
        $this->products->update($id, ProductRequest::fromArray($request->all()));
        Response::json();
    }

    public function delete(Request $request): void
    {
        $this->auth->needAdmin();
        $this->products->delete((int) $request->input('id_producto', '0'));
        Response::json();
    }

    public function updateStock(Request $request): void
    {
        $this->auth->needAdmin();
        $productId = (int) $request->input('id_producto', '0');
        $newStock = (int) $request->input('nuevo_stock', '-1');
        $this->products->updateStock($productId, $newStock);
        Response::json();
    }

    public function listDeleted(?Request $request = null): void
    {
        $this->auth->needAdmin();
        Response::json(['data' => $this->products->listDeleted()]);
    }

    public function restore(Request $request): void
    {
        $this->auth->needAdmin();
        $id = (int) $request->input('id_producto', $request->input('id', '0'));
        $this->products->restore($id);
        Response::json();
    }
}

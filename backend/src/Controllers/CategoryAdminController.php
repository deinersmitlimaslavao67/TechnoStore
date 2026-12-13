<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Services\AuthService;
use App\Http\Request\CategoryRequest;
use App\Services\CategoryService;

class CategoryAdminController
{
    public function __construct(
        private CategoryService $categories,
        private AuthService $auth
    ) {
    }

    public function create(Request $request): void
    {
        $this->auth->needAdmin();
        $this->categories->create(CategoryRequest::fromArray($request->all()));
        Response::json();
    }

    public function update(Request $request): void
    {
        $this->auth->needAdmin();
        $id = (int) $request->input('id_categoria', '0');
        $this->categories->update($id, CategoryRequest::fromArray($request->all()));
        Response::json();
    }

    public function delete(Request $request): void
    {
        $this->auth->needAdmin();
        $this->categories->delete((int) $request->input('id_categoria', '0'));
        Response::json();
    }

    public function listDeleted(?Request $request = null): void
    {
        $this->auth->needAdmin();
        Response::json(['data' => $this->categories->listDeleted()]);
    }

    public function restore(Request $request): void
    {
        $this->auth->needAdmin();
        $id = (int) $request->input('id_categoria', $request->input('id', '0'));
        $this->categories->restore($id);
        Response::json();
    }
}

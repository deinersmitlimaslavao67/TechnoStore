<?php

namespace App\Controllers;

use App\Core\Response;
use App\Models\Category;
use App\Services\AuthService;
use InvalidArgumentException;
use RuntimeException;

class CategoryAdminController
{
    public function __construct(private Category $categories)
    {
    }

    public function create(array $input): never
    {
        AuthService::needAdmin();
        try {
            $this->categories->create(
                (string)($input['nombre'] ?? ''),
                isset($input['descripcion']) ? (string)$input['descripcion'] : null
            );
        } catch (InvalidArgumentException | RuntimeException $e) {
            Response::error($e->getMessage(), $e->getCode() ?: 400);
        }
        Response::json();
    }

    public function update(array $input): never
    {
        AuthService::needAdmin();
        try {
            $this->categories->update(
                (int)($input['id_categoria'] ?? 0),
                (string)($input['nombre'] ?? ''),
                isset($input['descripcion']) ? (string)$input['descripcion'] : null
            );
        } catch (InvalidArgumentException | RuntimeException $e) {
            Response::error($e->getMessage(), $e->getCode() ?: 400);
        }
        Response::json();
    }

    public function delete(int $categoryId): never
    {
        AuthService::needAdmin();
        $this->categories->softDelete($categoryId);
        Response::json();
    }

    public function listDeleted(): never
    {
        AuthService::needAdmin();
        Response::json(['data' => $this->categories->listDeleted()]);
    }

    public function restore(int $categoryId): never
    {
        AuthService::needAdmin();
        try {
            $this->categories->restore($categoryId);
        } catch (RuntimeException $e) {
            Response::error($e->getMessage(), $e->getCode() ?: 400);
        }
        Response::json();
    }
}

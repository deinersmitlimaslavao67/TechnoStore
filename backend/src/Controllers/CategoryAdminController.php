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

<<<<<<< HEAD
    public function create(array $input): never
=======
    public function create(array $input): void
>>>>>>> ac77e2f4613a9f9e065796649c8536bea5ad63ee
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

<<<<<<< HEAD
    public function update(array $input): never
=======
    public function update(array $input): void
>>>>>>> ac77e2f4613a9f9e065796649c8536bea5ad63ee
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

<<<<<<< HEAD
    public function delete(int $categoryId): never
=======
    public function delete(int $categoryId): void
>>>>>>> ac77e2f4613a9f9e065796649c8536bea5ad63ee
    {
        AuthService::needAdmin();
        $this->categories->softDelete($categoryId);
        Response::json();
    }

<<<<<<< HEAD
    public function listDeleted(): never
=======
    public function listDeleted(): void
>>>>>>> ac77e2f4613a9f9e065796649c8536bea5ad63ee
    {
        AuthService::needAdmin();
        Response::json(['data' => $this->categories->listDeleted()]);
    }

<<<<<<< HEAD
    public function restore(int $categoryId): never
=======
    public function restore(int $categoryId): void
>>>>>>> ac77e2f4613a9f9e065796649c8536bea5ad63ee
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

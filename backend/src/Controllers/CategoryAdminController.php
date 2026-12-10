<?php

namespace App\Controllers;

use App\Core\Response;
use App\Domain\Entity\Category;
use App\Domain\Exception\NotFoundException;
use App\Repository\Contract\CategoryRepositoryInterface;
use App\Services\AuthService;

class CategoryAdminController
{
    public function __construct(
        private CategoryRepositoryInterface $categories,
        private AuthService $auth
    ) {
    }

    public function create(array $input): void
    {
        $this->auth->needAdmin();
        $category = new Category(
            (string) ($input['nombre'] ?? ''),
            isset($input['descripcion']) ? (string) $input['descripcion'] : null
        );
        $this->categories->create($category);
        Response::json();
    }

    public function update(array $input): void
    {
        $this->auth->needAdmin();
        $id = (int) ($input['id_categoria'] ?? 0);
        $category = new Category(
            (string) ($input['nombre'] ?? ''),
            isset($input['descripcion']) ? (string) $input['descripcion'] : null,
            $id
        );
        $this->categories->update($id, $category);
        Response::json();
    }

    public function delete(int $categoryId): void
    {
        $this->auth->needAdmin();
        $this->categories->softDelete($categoryId);
        Response::json();
    }

    public function listDeleted(): void
    {
        $this->auth->needAdmin();
        Response::json(['data' => $this->categories->listDeleted()]);
    }

    public function restore(int $categoryId): void
    {
        $this->auth->needAdmin();
        if (!$this->categories->existsDeleted($categoryId)) {
            throw new NotFoundException('Categoría no encontrada entre las eliminadas');
        }
        $this->categories->restore($categoryId);
        Response::json();
    }
}

<?php

declare(strict_types=1);

namespace App\Services;

use App\Http\Request\CategoryRequest;

use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Repository\Contract\CategoryRepositoryInterface;

/**
 * Servicio de aplicación para categorías de productos y su papelera lógica.
 */
class CategoryService implements Restorable
{
    public function __construct(private CategoryRepositoryInterface $categories)
    {
    }

    public function listActive(): array
    {
        return $this->categories->listActive();
    }

    public function create(CategoryRequest $request): void
    {
        $this->categories->create($request->toEntity());
    }

    public function update(int $id, CategoryRequest $request): void
    {
        if ($id <= 0) {
            throw new ValidationException('Categoría no válida');
        }

        $this->categories->update($id, $request->toEntity($id));
    }

    public function delete(int $categoryId): void
    {
        if ($categoryId <= 0) {
            throw new ValidationException('Categoría no válida');
        }

        $this->categories->softDelete($categoryId);
    }

    public function trashType(): string
    {
        return 'categoria';
    }

    public function listDeleted(): array
    {
        return $this->categories->listDeleted();
    }

    public function restore(int $id): void
    {
        if (!$this->categories->existsDeleted($id)) {
            throw new NotFoundException('Categoría no encontrada entre las eliminadas');
        }

        $this->categories->restore($id);
    }
}

<?php

class CategoryAdminController
{
    public function __construct(private Category $categories)
    {
    }

    public function create(array $input): void
    {
        needAdmin();
        try {
            $this->categories->create(
                (string)($input['nombre'] ?? ''),
                isset($input['descripcion']) ? (string)$input['descripcion'] : null
            );
        } catch (InvalidArgumentException | RuntimeException $e) {
            fail($e->getMessage(), $e->getCode() ?: 400);
        }
        out();
    }

    public function update(array $input): void
    {
        needAdmin();
        try {
            $this->categories->update(
                (int)($input['id_categoria'] ?? 0),
                (string)($input['nombre'] ?? ''),
                isset($input['descripcion']) ? (string)$input['descripcion'] : null
            );
        } catch (InvalidArgumentException | RuntimeException $e) {
            fail($e->getMessage(), $e->getCode() ?: 400);
        }
        out();
    }

    public function delete(int $categoryId): void
    {
        needAdmin();
        $this->categories->softDelete($categoryId);
        out();
    }

    public function listDeleted(): void
    {
        needAdmin();
        out(['data' => $this->categories->listDeleted()]);
    }

    public function restore(int $categoryId): void
    {
        needAdmin();
        try {
            $this->categories->restore($categoryId);
        } catch (RuntimeException $e) {
            fail($e->getMessage(), $e->getCode() ?: 400);
        }
        out();
    }
}

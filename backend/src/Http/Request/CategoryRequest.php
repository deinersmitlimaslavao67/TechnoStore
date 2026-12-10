<?php

declare(strict_types=1);

namespace App\Http\Request;

use App\Domain\Entity\Category;
use App\Domain\Exception\ValidationException;

/**
 * Request DTO validado para crear o actualizar categorías.
 */
final class CategoryRequest
{
    public function __construct(
        public readonly string $name,
        public readonly ?string $description = null
    ) {
    }

    public static function fromArray(array $input): self
    {
        $name = isset($input['nombre']) ? trim((string) $input['nombre']) : '';
        if ($name === '') {
            throw new ValidationException('El nombre es obligatorio');
        }

        $description = isset($input['descripcion']) ? trim((string) $input['descripcion']) : '';

        return new self(
            name: $name,
            description: $description !== '' ? $description : null
        );
    }

    public function toEntity(?int $id = null): Category
    {
        return new Category(
            name: $this->name,
            description: $this->description,
            id: $id
        );
    }
}

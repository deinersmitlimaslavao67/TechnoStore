<?php

declare(strict_types=1);

namespace App\Domain\Entity;

use InvalidArgumentException;

/**
 * Entidad de dominio para una categoría de productos.
 */
class Category
{
    public ?int $id;
    public string $name;
    public ?string $description;
    public bool $active;

    public function __construct(
        string $name,
        ?string $description = null,
        ?int $id = null,
        bool $active = true
    ) {
        $cleanName = trim($name);
        if ($cleanName === '') {
            throw new InvalidArgumentException('El nombre es obligatorio', 400);
        }

        $cleanDesc = $description !== null ? trim($description) : null;
        $this->id = $id;
        $this->name = $cleanName;
        $this->description = $cleanDesc !== '' ? $cleanDesc : null;
        $this->active = $active;
    }

    public static function fromArray(array $row): self
    {
        return new self(
            name: (string) ($row['nombre'] ?? ''),
            description: isset($row['descripcion']) ? (string) $row['descripcion'] : null,
            id: isset($row['id_categoria']) ? (int) $row['id_categoria'] : null,
            active: isset($row['activa']) ? (bool) $row['activa'] : true
        );
    }

    public function rename(string $name, ?string $description = null): void
    {
        $cleanName = trim($name);
        if ($cleanName === '') {
            throw new InvalidArgumentException('El nombre es obligatorio', 400);
        }
        $cleanDesc = $description !== null ? trim($description) : null;

        $this->name = $cleanName;
        $this->description = $cleanDesc !== '' ? $cleanDesc : null;
    }
}

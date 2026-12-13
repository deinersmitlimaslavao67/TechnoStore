<?php

declare(strict_types=1);

namespace App\Domain\Entity;

use App\Domain\ValueObject\Money;
use InvalidArgumentException;
use RuntimeException;

/**
 * Entidad de dominio para un producto del catálogo.
 */
class Product
{
    public ?int $id;
    public int $categoryId;
    public string $name;
    public ?string $brand;
    public ?string $description;
    public ?string $specifications;
    public Money $price;
    public int $stock;
    public ?string $imageUrl;
    public bool $featured;
    public bool $active;

    public function __construct(
        int $categoryId,
        string $name,
        Money $price,
        int $stock,
        ?string $brand = null,
        ?string $description = null,
        ?string $specifications = null,
        ?string $imageUrl = null,
        bool $featured = false,
        ?int $id = null,
        bool $active = true
    ) {
        $cleanImg = $imageUrl !== null ? trim($imageUrl) : '';

        $this->id = $id;
        $this->categoryId = $categoryId;
        $this->name = trim($name);
        $this->brand = ($brand !== null && trim($brand) !== '') ? trim($brand) : null;
        $this->description = ($description !== null && trim($description) !== '') ? trim($description) : null;
        $this->specifications = ($specifications !== null && trim($specifications) !== '') ? trim($specifications) : null;
        $this->price = $price;
        $this->stock = $stock;
        $this->imageUrl = $cleanImg !== '' ? $cleanImg : null;
        $this->featured = $featured;
        $this->active = $active;
    }

    public static function fromArray(array $row): self
    {
        return new self(
            categoryId: (int) ($row['id_categoria'] ?? 0),
            name: (string) ($row['nombre'] ?? ''),
            price: Money::fromFloat((float) ($row['precio'] ?? 0)),
            stock: (int) ($row['stock'] ?? 0),
            brand: isset($row['marca']) ? (string) $row['marca'] : null,
            description: isset($row['descripcion']) ? (string) $row['descripcion'] : null,
            specifications: isset($row['especificaciones']) ? (string) $row['especificaciones'] : null,
            imageUrl: isset($row['imagen_url']) ? (string) $row['imagen_url'] : null,
            featured: !empty($row['destacado']),
            id: isset($row['id_producto']) ? (int) $row['id_producto'] : null,
            active: isset($row['activo']) ? (bool) $row['activo'] : true
        );
    }

    public function hasStockFor(int $quantity): bool
    {
        return $quantity > 0 && $this->stock >= $quantity;
    }

    public function deductStock(int $quantity): void
    {
        if ($quantity <= 0) {
            throw new InvalidArgumentException('La cantidad debe ser mayor que cero', 400);
        }
        if ($this->stock < $quantity) {
            throw new RuntimeException("Stock insuficiente de {$this->name} (quedan {$this->stock})", 400);
        }

        $this->stock -= $quantity;
    }

    public function restoreStock(int $quantity): void
    {
        if ($quantity <= 0) {
            throw new InvalidArgumentException('La cantidad debe ser mayor que cero', 400);
        }

        $this->stock += $quantity;
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Request;

use App\Domain\Entity\Product;
use App\Domain\Exception\ValidationException;
use App\Domain\ValueObject\Money;
use InvalidArgumentException;

/**
 * Request DTO validado para crear o actualizar productos del catálogo.
 */
final class ProductRequest
{
    public function __construct(
        public readonly int $categoryId,
        public readonly string $name,
        public readonly Money $price,
        public readonly int $stock,
        public readonly ?string $brand = null,
        public readonly ?string $description = null,
        public readonly ?string $specifications = null,
        public readonly ?string $imageUrl = null,
        public readonly bool $featured = false
    ) {
    }

    public static function fromArray(array $input): self
    {
        $clean = static fn(string $key, string $default = ''): string =>
            isset($input[$key]) ? trim((string) $input[$key]) : $default;

        $categoryId = (int) $clean('id_categoria', '0');
        $name = $clean('nombre');
        $rawPrice = $clean('precio', '');
        $rawStock = $clean('stock', '');

        if ($categoryId <= 0) {
            throw new ValidationException('Selecciona una categoría válida');
        }
        if ($name === '' || $rawPrice === '' || !is_numeric($rawPrice) || $rawStock === '' || !is_numeric($rawStock)) {
            throw new ValidationException('Revisa nombre, precio y stock');
        }

        $priceFloat = (float) $rawPrice;
        $stock = (int) $rawStock;
        if ($priceFloat < 0 || $stock < 0) {
            throw new ValidationException('Revisa nombre, precio y stock');
        }

        try {
            $price = Money::fromFloat($priceFloat);
        } catch (InvalidArgumentException $e) {
            throw new ValidationException($e->getMessage(), 0, $e);
        }

        $imageUrl = ImageUrlValidator::validateOptional(
            $input['imagen_url'] ?? null,
            'La imagen debe ser una ruta como img/foto.jpg o una URL http(s) sin espacios'
        );

        $brand = $clean('marca');
        $description = $clean('descripcion');
        $specifications = $clean('especificaciones');

        return new self(
            categoryId: $categoryId,
            name: $name,
            price: $price,
            stock: $stock,
            brand: $brand !== '' ? $brand : null,
            description: $description !== '' ? $description : null,
            specifications: $specifications !== '' ? $specifications : null,
            imageUrl: $imageUrl,
            featured: !empty($input['destacado'])
        );
    }

    public function toEntity(?int $id = null): Product
    {
        return new Product(
            categoryId: $this->categoryId,
            name: $this->name,
            price: $this->price,
            stock: $this->stock,
            brand: $this->brand,
            description: $this->description,
            specifications: $this->specifications,
            imageUrl: $this->imageUrl,
            featured: $this->featured,
            id: $id
        );
    }
}

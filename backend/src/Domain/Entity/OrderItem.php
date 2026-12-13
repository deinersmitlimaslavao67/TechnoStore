<?php

declare(strict_types=1);

namespace App\Domain\Entity;

use App\Domain\ValueObject\Money;
use InvalidArgumentException;

/**
 * Entidad de dominio que representa una línea dentro de un pedido.
 */
class OrderItem
{
    public ?int $id;
    public int $orderId;
    public int $productId;
    public int $quantity;
    public Money $unitPrice;
    public string $productName;
    public ?string $brand;

    public function __construct(
        int $orderId,
        int $productId,
        int $quantity,
        Money $unitPrice,
        string $productName = '',
        ?string $brand = null,
        ?int $id = null
    ) {
        if ($quantity <= 0) {
            throw new InvalidArgumentException('La cantidad debe ser mayor a 0', 400);
        }

        $this->id = $id;
        $this->orderId = $orderId;
        $this->productId = $productId;
        $this->quantity = $quantity;
        $this->unitPrice = $unitPrice;
        $this->productName = trim($productName);
        $this->brand = ($brand !== null && trim($brand) !== '') ? trim($brand) : null;
    }

    public function subtotal(): Money
    {
        return $this->unitPrice->multiply($this->quantity);
    }

    public static function fromArray(array $row): self
    {
        return new self(
            orderId: (int) ($row['id_pedido'] ?? 0),
            productId: (int) ($row['id_producto'] ?? 0),
            quantity: (int) ($row['cantidad'] ?? 1),
            unitPrice: Money::fromFloat((float) ($row['precio_unitario'] ?? $row['precio'] ?? 0)),
            productName: (string) ($row['producto'] ?? $row['nombre'] ?? ''),
            brand: isset($row['marca']) ? (string) $row['marca'] : null,
            id: isset($row['id_detalle']) ? (int) $row['id_detalle'] : null
        );
    }
}

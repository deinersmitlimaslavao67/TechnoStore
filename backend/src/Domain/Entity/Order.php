<?php

declare(strict_types=1);

namespace App\Domain\Entity;

use App\Domain\Enum\OrderStatus;
use App\Domain\Enum\PaymentMethod;
use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\Money;
use RuntimeException;

/**
 * Entidad de dominio de Pedido con comportamiento de confirmación, cancelación y total.
 */
class Order
{
    public ?int $id;
    public int $userId;
    public OrderStatus $status;
    public ?PaymentMethod $paymentMethod;
    public ?Address $shippingAddress;
    public ?string $createdAt;
    public ?string $purchasedAt;

    /** @var OrderItem[] */
    private array $items = [];

    /**
     * @param OrderItem[] $items
     */
    public function __construct(
        int $userId,
        OrderStatus $status = OrderStatus::Carrito,
        ?PaymentMethod $paymentMethod = null,
        ?Address $shippingAddress = null,
        array $items = [],
        ?int $id = null,
        ?string $createdAt = null,
        ?string $purchasedAt = null
    ) {
        $this->id = $id;
        $this->userId = $userId;
        $this->status = $status;
        $this->paymentMethod = $paymentMethod;
        $this->shippingAddress = $shippingAddress;
        $this->createdAt = $createdAt;
        $this->purchasedAt = $purchasedAt;

        foreach ($items as $item) {
            $this->addItem($item);
        }
    }

    /**
     * @return OrderItem[]
     */
    public function items(): array
    {
        return $this->items;
    }

    public function addItem(OrderItem $item): void
    {
        $this->items[] = $item;
    }

    public function total(): Money
    {
        $total = Money::zero();
        foreach ($this->items as $item) {
            $total = $total->add($item->subtotal());
        }

        return $total;
    }

    public function confirm(PaymentMethod $paymentMethod, Address $shippingAddress): void
    {
        if ($this->status !== OrderStatus::Carrito) {
            throw new RuntimeException('Este pedido ya fue procesado', 400);
        }
        if ($this->items === []) {
            throw new RuntimeException('Tu carrito está vacío', 400);
        }

        $this->paymentMethod = $paymentMethod;
        $this->shippingAddress = $shippingAddress;
        $this->status = $paymentMethod->isDigital()
            ? OrderStatus::Pagado
            : OrderStatus::Pendiente;
    }

    public function cancel(): void
    {
        $this->transitionTo(OrderStatus::Cancelado);
    }

    public function transitionTo(OrderStatus $nextStatus): void
    {
        if (!$this->status->canTransitionTo($nextStatus)) {
            throw new RuntimeException(
                "No se puede pasar un pedido de {$this->status->value} a {$nextStatus->value}",
                400
            );
        }

        $this->status = $nextStatus;
    }

    public static function fromArray(array $row, array $itemRows = []): self
    {
        $status = isset($row['estado'])
            ? OrderStatus::from((string) $row['estado'])
            : OrderStatus::Carrito;

        $paymentMethod = !empty($row['metodo_pago'])
            ? PaymentMethod::tryFrom((string) $row['metodo_pago'])
            : null;

        $shippingAddress = Address::fromNullable(
            $row['pais_envio'] ?? null,
            $row['ciudad_envio'] ?? null,
            $row['barrio_envio'] ?? null,
            $row['direccion_envio'] ?? null
        );

        $items = array_map(
            static fn(array $itemRow): OrderItem => OrderItem::fromArray($itemRow),
            $itemRows
        );

        return new self(
            userId: (int) ($row['id_usuario'] ?? 0),
            status: $status,
            paymentMethod: $paymentMethod,
            shippingAddress: $shippingAddress,
            items: $items,
            id: isset($row['id_pedido']) ? (int) $row['id_pedido'] : null,
            createdAt: isset($row['fecha_creacion']) ? (string) $row['fecha_creacion'] : null,
            purchasedAt: isset($row['fecha_compra']) ? (string) $row['fecha_compra'] : null
        );
    }
}

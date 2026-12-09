<?php

declare(strict_types=1);

namespace App\Domain\ValueObject;

use InvalidArgumentException;

/**
 * Value Object inmutable para montos monetarios (COP, 2 decimales).
 */
final class Money
{
    public readonly float $amount;

    public function __construct(float $amount)
    {
        $rounded = round($amount, 2);
        if ($rounded < 0.0) {
            throw new InvalidArgumentException('El monto no puede ser negativo', 400);
        }

        $this->amount = $rounded === -0.0 ? 0.0 : $rounded;
    }

    public static function zero(): self
    {
        return new self(0.0);
    }

    public static function fromFloat(float $amount): self
    {
        return new self($amount);
    }

    public function add(self $other): self
    {
        return new self($this->amount + $other->amount);
    }

    public function subtract(self $other): self
    {
        $diff = round($this->amount - $other->amount, 2);
        if ($diff < 0.0) {
            throw new InvalidArgumentException('El monto resultante no puede ser negativo', 400);
        }

        return new self($diff);
    }

    public function multiply(int|float $factor): self
    {
        if ($factor < 0) {
            throw new InvalidArgumentException('El factor no puede ser negativo', 400);
        }

        return new self($this->amount * $factor);
    }

    public function isGreaterThan(self $other): bool
    {
        return $this->amount > $other->amount;
    }

    public function equals(self $other): bool
    {
        return abs($this->amount - $other->amount) < 0.005;
    }

    public function formatCop(): string
    {
        return '$' . number_format($this->amount, 0, ',', '.');
    }
}

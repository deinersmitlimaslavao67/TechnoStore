<?php

declare(strict_types=1);

namespace App\Domain\ValueObject;

use InvalidArgumentException;
use Stringable;

/**
 * Value Object inmutable para correos electrónicos validados.
 */
final class Email implements Stringable
{
    public readonly string $value;

    public function __construct(string $email)
    {
        $normalized = trim($email);
        if ($normalized === '' || !filter_var($normalized, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Correo no válido', 400);
        }
        if (mb_strlen($normalized) > 120) {
            throw new InvalidArgumentException('El correo admite máximo 120 caracteres', 400);
        }

        $this->value = $normalized;
    }

    public static function fromString(string $email): self
    {
        return new self($email);
    }

    public function equals(self $other): bool
    {
        return strcasecmp($this->value, $other->value) === 0;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Entity;

use App\Domain\Exception\InsufficientFundsException;
use App\Domain\Exception\ValidationException;
use App\Domain\ValueObject\Money;

/**
 * Entidad de dominio para la billetera digital de un usuario.
 */
final class Wallet
{
    private float $balance;

    public function __construct(
        private readonly int $userId,
        float $balance = 0.0
    ) {
        $this->balance = round($balance, 2);
    }

    public function userId(): int
    {
        return $this->userId;
    }

    public function balance(): float
    {
        return $this->balance;
    }

    public function credit(float $amount): float
    {
        $amount = round($amount, 2);
        if ($amount <= 0) {
            throw new ValidationException('Monto inválido');
        }

        $this->balance = round($this->balance + $amount, 2);
        return $this->balance;
    }

    public function debit(float $amount): float
    {
        $amount = round($amount, 2);
        if ($amount <= 0) {
            throw new ValidationException('Monto inválido');
        }

        if (round($this->balance - $amount, 2) < 0) {
            throw new InsufficientFundsException(
                'Saldo digital insuficiente: tienes ' . Money::fromFloat($this->balance)->formatCop()
                . ' y el pedido cuesta ' . Money::fromFloat($amount)->formatCop()
            );
        }

        $this->balance = round($this->balance - $amount, 2);
        return $this->balance;
    }
}

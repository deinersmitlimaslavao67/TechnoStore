<?php

declare(strict_types=1);

namespace App\Domain\Enum;

/**
 * Tipos de movimiento de saldo en la billetera digital.
 */
enum TransactionType: string
{
    case Recarga = 'RECARGA';
    case Pago = 'PAGO';
    case Reembolso = 'REEMBOLSO';

    public function isDebit(): bool
    {
        return $this === self::Pago;
    }
}

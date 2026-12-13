<?php

declare(strict_types=1);

namespace App\Domain\Enum;

/**
 * Métodos de pago aceptados al confirmar un pedido.
 */
enum PaymentMethod: string
{
    case TarjetaCredito = 'Tarjeta crédito';
    case PSE = 'PSE';
    case Nequi = 'Nequi';
    case Contraentrega = 'Contraentrega';
    case DineroDigital = 'Dinero digital';

    public function isDigital(): bool
    {
        return $this === self::DineroDigital;
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Enum;

/**
 * Estados del ciclo de vida de un pedido y sus transiciones permitidas.
 */
enum OrderStatus: string
{
    case Carrito = 'CARRITO';
    case Pendiente = 'PENDIENTE';
    case Pagado = 'PAGADO';
    case Enviado = 'ENVIADO';
    case Entregado = 'ENTREGADO';
    case Cancelado = 'CANCELADO';

    /**
     * @return self[]
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Pendiente => [self::Pagado, self::Cancelado],
            self::Pagado    => [self::Enviado, self::Cancelado],
            self::Enviado   => [self::Entregado, self::Cancelado],
            self::Carrito, self::Entregado, self::Cancelado => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }

    /**
     * Estados que cuentan como compras confirmadas y no canceladas.
     *
     * @return self[]
     */
    public static function purchasedCases(): array
    {
        return [
            self::Pendiente,
            self::Pagado,
            self::Enviado,
            self::Entregado,
        ];
    }
}

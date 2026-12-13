<?php

declare(strict_types=1);

namespace App\Report;

use App\Domain\Enum\OrderStatus;

/**
 * Reporte de pedidos en estado ENVIADO.
 */
class ShippedOrdersReport extends OrdersByStatusReport
{
    public function key(): string
    {
        return 'pedidos_enviados';
    }

    public function baseFilename(): string
    {
        return 'Reporte_Pedidos_Enviados';
    }

    protected function status(): OrderStatus
    {
        return OrderStatus::Enviado;
    }

    protected function sheetTitle(): string
    {
        return 'Pedidos enviados';
    }
}

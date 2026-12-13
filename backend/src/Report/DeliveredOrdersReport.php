<?php

declare(strict_types=1);

namespace App\Report;

use App\Domain\Enum\OrderStatus;

/**
 * Reporte de pedidos en estado ENTREGADO.
 */
class DeliveredOrdersReport extends OrdersByStatusReport
{
    public function key(): string
    {
        return 'pedidos_entregados';
    }

    public function baseFilename(): string
    {
        return 'Reporte_Pedidos_Entregados';
    }

    protected function status(): OrderStatus
    {
        return OrderStatus::Entregado;
    }

    protected function sheetTitle(): string
    {
        return 'Pedidos entregados';
    }
}

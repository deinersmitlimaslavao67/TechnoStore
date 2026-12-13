<?php

declare(strict_types=1);

namespace App\Report;

use App\Domain\Enum\OrderStatus;

/**
 * Reporte de pedidos en estado PENDIENTE.
 */
class PendingOrdersReport extends OrdersByStatusReport
{
    public function key(): string
    {
        return 'pedidos_pendientes';
    }

    public function baseFilename(): string
    {
        return 'Reporte_Pedidos_Pendientes';
    }

    protected function status(): OrderStatus
    {
        return OrderStatus::Pendiente;
    }

    protected function sheetTitle(): string
    {
        return 'Pedidos pendientes';
    }
}

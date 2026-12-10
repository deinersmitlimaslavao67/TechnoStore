<?php

declare(strict_types=1);

namespace App\Report;

use App\Repository\Pdo\ReportRepository;
use App\Services\Contract\ExporterInterface;

/**
 * Reporte de usuarios que han confirmado al menos un pedido.
 */
class UsersWithOrdersReport implements ReportInterface
{
    public function __construct(private ReportRepository $repository)
    {
    }

    public function key(): string
    {
        return 'usuarios_con_pedidos';
    }

    public function baseFilename(): string
    {
        return 'Reporte_Usuarios_Con_Pedidos';
    }

    public function populate(ExporterInterface $exporter): void
    {
        $rows = $this->repository->getUsersWithOrders();

        $columns = [
            ['ID', 'id_usuario', 'entero'],
            ['Nombre', 'nombre', 'texto'],
            ['Apellido', 'apellido', 'texto'],
            ['Correo', 'correo', 'texto'],
            ['Teléfono', 'telefono', 'texto'],
            ['Rol', 'rol', 'texto'],
            ['Cuenta', 'estado_cuenta', 'texto'],
            ['Pedidos realizados', 'pedidos_realizados', 'entero'],
            ['Pedidos cancelados', 'cancelados', 'entero'],
            ['Total comprado', 'total_comprado', 'dinero'],
            ['Último pedido', 'ultimo_pedido', 'texto'],
        ];

        $exporter->addSheet('Usuarios con pedidos', $columns, $rows, ['pedidos_realizados', 'cancelados', 'total_comprado']);
    }
}

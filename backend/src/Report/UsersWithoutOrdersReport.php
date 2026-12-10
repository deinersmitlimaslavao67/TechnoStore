<?php

declare(strict_types=1);

namespace App\Report;

use App\Repository\Pdo\ReportRepository;
use App\Services\Contract\ExporterInterface;

/**
 * Reporte de clientes activos que aún no han realizado ningún pedido.
 */
class UsersWithoutOrdersReport implements ReportInterface
{
    public function __construct(private ReportRepository $repository)
    {
    }

    public function key(): string
    {
        return 'usuarios_sin_pedidos';
    }

    public function baseFilename(): string
    {
        return 'Reporte_Usuarios_Sin_Pedidos';
    }

    public function populate(ExporterInterface $exporter): void
    {
        $rows = $this->repository->getUsersWithoutOrders();

        $columns = [
            ['ID', 'id_usuario', 'entero'],
            ['Nombre', 'nombre', 'texto'],
            ['Apellido', 'apellido', 'texto'],
            ['Correo', 'correo', 'texto'],
            ['Teléfono', 'telefono', 'texto'],
            ['Dirección', 'direccion', 'texto'],
            ['Fecha de registro', 'fecha_registro', 'texto'],
            ['Carrito abierto', 'carrito_abierto', 'texto'],
        ];

        $exporter->addSheet('Usuarios sin pedidos', $columns, $rows);
    }
}

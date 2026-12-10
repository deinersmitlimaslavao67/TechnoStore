<?php

declare(strict_types=1);

namespace App\Report;

use App\Domain\Enum\OrderStatus;
use App\Repository\Pdo\ReportRepository;
use App\Services\Contract\ExporterInterface;

/**
 * Estrategia base para reportes de pedidos filtrados por estado con su detalle de productos.
 */
abstract class OrdersByStatusReport implements ReportInterface
{
    public function __construct(private ReportRepository $repository)
    {
    }

    abstract protected function status(): OrderStatus;

    abstract protected function sheetTitle(): string;

    public function populate(ExporterInterface $exporter): void
    {
        $colPedidos = [
            ['# Pedido', 'id_pedido', 'entero'],
            ['Cliente', 'cliente', 'texto'],
            ['Correo', 'correo', 'texto'],
            ['Teléfono', 'telefono', 'texto'],
            ['Fecha de creación', 'fecha_creacion', 'texto'],
            ['Fecha de compra', 'fecha_compra', 'texto'],
            ['Método de pago', 'metodo_pago', 'texto'],
            ['Dirección de envío', 'direccion_envio', 'texto'],
            ['Unidades', 'unidades', 'entero'],
            ['Total', 'total', 'dinero'],
        ];
        $colDetalle = [
            ['# Pedido', 'id_pedido', 'entero'],
            ['Producto', 'producto', 'texto'],
            ['Marca', 'marca', 'texto'],
            ['Categoría', 'categoria', 'texto'],
            ['Cantidad', 'cantidad', 'entero'],
            ['Precio unitario', 'precio_unitario', 'dinero'],
            ['Subtotal', 'subtotal', 'dinero'],
        ];

        $status = $this->status();
        $pedidos = $this->repository->getOrdersByStatus($status);
        $detalle = $this->repository->getOrderDetailsByStatus($status);

        $exporter->addSheet($this->sheetTitle(), $colPedidos, $pedidos, ['unidades', 'total']);
        $exporter->addSheet('Detalle de productos', $colDetalle, $detalle, ['cantidad', 'subtotal']);
    }
}

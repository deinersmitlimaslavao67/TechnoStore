<?php

declare(strict_types=1);

namespace App\Report;

use App\Repository\Pdo\ReportRepository;
use App\Services\Contract\ExporterInterface;

/**
 * Reporte de los 10 productos más comprados y los 10 menos comprados.
 */
class TopAndBottomProductsReport implements ReportInterface
{
    public function __construct(private ReportRepository $repository)
    {
    }

    public function key(): string
    {
        return 'productos_mas_menos_comprados';
    }

    public function baseFilename(): string
    {
        return 'Reporte_Productos_Mas_y_Menos_Comprados';
    }

    public function populate(ExporterInterface $exporter): void
    {
        $colProductos = [
            ['Posición', 'posicion', 'entero'],
            ['ID', 'id_producto', 'entero'],
            ['Producto', 'nombre', 'texto'],
            ['Marca', 'marca', 'texto'],
            ['Categoría', 'categoria', 'texto'],
            ['Unidades vendidas', 'unidades_vendidas', 'entero'],
            ['Pedidos', 'pedidos', 'entero'],
            ['Ingresos', 'ingresos', 'dinero'],
            ['Stock actual', 'stock', 'entero'],
            ['Estado', 'estado_producto', 'texto'],
        ];

        $mas = $this->withPosition($this->repository->getMostPurchasedProducts());
        $menos = $this->withPosition($this->repository->getLeastPurchasedProducts());
        $sumar = ['unidades_vendidas', 'pedidos', 'ingresos'];

        $exporter->addSheet('Más comprados', $colProductos, $mas, $sumar);
        $exporter->addSheet('Menos comprados', $colProductos, $menos, $sumar);
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private function withPosition(array $rows): array
    {
        foreach ($rows as $index => $row) {
            $rows[$index] = ['posicion' => $index + 1] + $row;
        }

        return $rows;
    }
}

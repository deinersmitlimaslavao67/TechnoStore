<?php

namespace App\Services;

use App\Domain\Enum\OrderStatus;
use App\Domain\Enum\Role;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PDO;

/**
 * Servicio de generación de los 6 reportes administrativos en Excel (.xlsx).
 */
class ReportService
{
    private const PRECIO_EXPR = 'COALESCE(d.precio_unitario, pr.precio)';

    public function __construct(private PDO $db)
    {
    }

    /**
     * @return array{0: OrderStatus, 1: string, 2: string}|null
     */
    private function statusReportConfig(string $type): ?array
    {
        return match ($type) {
            'pedidos_entregados' => [OrderStatus::Entregado, 'Pedidos_Entregados', 'Pedidos entregados'],
            'pedidos_pendientes' => [OrderStatus::Pendiente, 'Pedidos_Pendientes', 'Pedidos pendientes'],
            'pedidos_enviados'   => [OrderStatus::Enviado,   'Pedidos_Enviados',   'Pedidos enviados'],
            default => null,
        };
    }

    /**
     * @return array{exporter: XlsxExporter, filename: string}
     */
    public function buildReport(string $type): array
    {
        $excel = new XlsxExporter();
        $statusConfig = $this->statusReportConfig($type);

        if ($statusConfig !== null) {
            [$estado, $archivo, $hoja] = $statusConfig;
            $this->populateOrdersByStatus($excel, $estado->value, $hoja);
            $baseName = 'Reporte_' . $archivo;
        } elseif ($type === 'usuarios_con_pedidos') {
            $this->populateUsersWithOrders($excel);
            $baseName = 'Reporte_Usuarios_Con_Pedidos';
        } elseif ($type === 'usuarios_sin_pedidos') {
            $this->populateUsersWithoutOrders($excel);
            $baseName = 'Reporte_Usuarios_Sin_Pedidos';
        } elseif ($type === 'productos_mas_menos_comprados') {
            $this->populateTopAndBottomProducts($excel);
            $baseName = 'Reporte_Productos_Mas_y_Menos_Comprados';
        } else {
            throw new InvalidArgumentException('Tipo de reporte no válido', 400);
        }

        $today = (new DateTimeImmutable('now', new DateTimeZone('America/Bogota')))->format('Y-m-d');

        return [
            'exporter' => $excel,
            'filename' => $baseName . '_' . $today . '.xlsx',
        ];
    }

    private function populateOrdersByStatus(XlsxExporter $excel, string $status, string $sheetName): void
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

        $pedidos = $this->query(
            'SELECT pe.id_pedido, CONCAT(u.nombre, " ", u.apellido) AS cliente, u.correo, u.telefono,
                    pe.fecha_creacion, pe.fecha_compra, pe.metodo_pago, pe.direccion_envio,
                    COALESCE(SUM(d.cantidad), 0) AS unidades,
                    COALESCE(SUM(d.cantidad * ' . self::PRECIO_EXPR . '), 0) AS total
               FROM pedido pe
               JOIN usuario u ON u.id_usuario = pe.id_usuario
               LEFT JOIN detalle_pedido d ON d.id_pedido = pe.id_pedido
               LEFT JOIN producto pr ON pr.id_producto = d.id_producto
              WHERE pe.estado = ?
              GROUP BY pe.id_pedido, u.nombre, u.apellido, u.correo, u.telefono,
                       pe.fecha_creacion, pe.fecha_compra, pe.metodo_pago, pe.direccion_envio
              ORDER BY COALESCE(pe.fecha_compra, pe.fecha_creacion) DESC, pe.id_pedido DESC',
            [$status]
        );

        $detalle = $this->query(
            'SELECT pe.id_pedido, pr.nombre AS producto, pr.marca, c.nombre AS categoria, d.cantidad,
                    ' . self::PRECIO_EXPR . ' AS precio_unitario,
                    d.cantidad * ' . self::PRECIO_EXPR . ' AS subtotal
               FROM pedido pe
               JOIN detalle_pedido d ON d.id_pedido = pe.id_pedido
               JOIN producto pr ON pr.id_producto = d.id_producto
               JOIN categoria c ON c.id_categoria = pr.id_categoria
              WHERE pe.estado = ?
              ORDER BY pe.id_pedido DESC, pr.nombre',
            [$status]
        );

        $excel->addSheet($sheetName, $colPedidos, $pedidos, ['unidades', 'total']);
        $excel->addSheet('Detalle de productos', $colDetalle, $detalle, ['cantidad', 'subtotal']);
    }

    private function populateUsersWithOrders(XlsxExporter $excel): void
    {
        $cancelado = OrderStatus::Cancelado->value;
        $carrito = OrderStatus::Carrito->value;

        $rows = $this->query(
            'SELECT u.id_usuario, u.nombre, u.apellido, u.correo, u.telefono, u.rol,
                    IF(u.activo, "Activo", "Eliminado") AS estado_cuenta,
                    COUNT(*) AS pedidos_realizados,
                    SUM(t.estado = ?) AS cancelados,
                    COALESCE(SUM(CASE WHEN t.estado <> ? THEN t.total ELSE 0 END), 0) AS total_comprado,
                    MAX(t.fecha_creacion) AS ultimo_pedido
               FROM usuario u
               JOIN (SELECT pe.id_pedido, pe.id_usuario, pe.estado, pe.fecha_creacion,
                            COALESCE(SUM(d.cantidad * ' . self::PRECIO_EXPR . '), 0) AS total
                       FROM pedido pe
                       LEFT JOIN detalle_pedido d ON d.id_pedido = pe.id_pedido
                       LEFT JOIN producto pr ON pr.id_producto = d.id_producto
                      WHERE pe.estado <> ?
                      GROUP BY pe.id_pedido, pe.id_usuario, pe.estado, pe.fecha_creacion) t ON t.id_usuario = u.id_usuario
              GROUP BY u.id_usuario, u.nombre, u.apellido, u.correo, u.telefono, u.rol, u.activo
              ORDER BY pedidos_realizados DESC, total_comprado DESC, u.nombre',
            [$cancelado, $cancelado, $carrito]
        );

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

        $excel->addSheet('Usuarios con pedidos', $columns, $rows, ['pedidos_realizados', 'cancelados', 'total_comprado']);
    }

    private function populateUsersWithoutOrders(XlsxExporter $excel): void
    {
        $carrito = OrderStatus::Carrito->value;
        $cliente = Role::Cliente->value;

        $rows = $this->query(
            'SELECT u.id_usuario, u.nombre, u.apellido, u.correo, u.telefono, u.direccion, u.fecha_registro,
                    IF(EXISTS (SELECT 1 FROM pedido c WHERE c.id_usuario = u.id_usuario AND c.estado = ?), "Sí", "No") AS carrito_abierto
               FROM usuario u
              WHERE u.rol = ? AND u.activo = TRUE
                AND NOT EXISTS (SELECT 1 FROM pedido pe WHERE pe.id_usuario = u.id_usuario AND pe.estado <> ?)
              ORDER BY u.fecha_registro DESC, u.id_usuario DESC',
            [$carrito, $cliente, $carrito]
        );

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

        $excel->addSheet('Usuarios sin pedidos', $columns, $rows);
    }

    private function populateTopAndBottomProducts(XlsxExporter $excel): void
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

        $purchasedValues = array_map(
            static fn(OrderStatus $status): string => $status->value,
            OrderStatus::purchasedCases()
        );
        $placeholders = implode(',', array_fill(0, count($purchasedValues), '?'));

        $ventas = '(SELECT d.id_producto, SUM(d.cantidad) AS unidades, COUNT(DISTINCT d.id_pedido) AS pedidos,
                           SUM(d.cantidad * ' . self::PRECIO_EXPR . ') AS ingresos
                      FROM detalle_pedido d
                      JOIN pedido pe ON pe.id_pedido = d.id_pedido
                      JOIN producto pr ON pr.id_producto = d.id_producto
                     WHERE pe.estado IN (' . $placeholders . ')
                     GROUP BY d.id_producto)';

        $mas = $this->query(
            'SELECT pr.id_producto, pr.nombre, pr.marca, c.nombre AS categoria,
                    v.unidades AS unidades_vendidas, v.pedidos, v.ingresos, pr.stock,
                    IF(pr.activo, "Activo", "Eliminado") AS estado_producto
               FROM producto pr
               JOIN categoria c ON c.id_categoria = pr.id_categoria
               JOIN ' . $ventas . ' v ON v.id_producto = pr.id_producto
              ORDER BY v.unidades DESC, v.ingresos DESC, pr.nombre
              LIMIT 10',
            $purchasedValues
        );

        $menos = $this->query(
            'SELECT pr.id_producto, pr.nombre, pr.marca, c.nombre AS categoria,
                    COALESCE(v.unidades, 0) AS unidades_vendidas,
                    COALESCE(v.pedidos, 0) AS pedidos,
                    COALESCE(v.ingresos, 0) AS ingresos,
                    pr.stock, "Activo" AS estado_producto
               FROM producto pr
               JOIN categoria c ON c.id_categoria = pr.id_categoria
               LEFT JOIN ' . $ventas . ' v ON v.id_producto = pr.id_producto
              WHERE pr.activo = TRUE
              ORDER BY unidades_vendidas ASC, pr.nombre
              LIMIT 10',
            $purchasedValues
        );

        $sumar = ['unidades_vendidas', 'pedidos', 'ingresos'];
        $excel->addSheet('Más comprados', $colProductos, $this->withPosition($mas), $sumar);
        $excel->addSheet('Menos comprados', $colProductos, $this->withPosition($menos), $sumar);
    }

    private function withPosition(array $rows): array
    {
        foreach ($rows as $index => $row) {
            $rows[$index] = ['posicion' => $index + 1] + $row;
        }
        return $rows;
    }

    private function query(string $sql, array $params = []): array
    {
        $st = $this->db->prepare($sql);
        $st->execute($params);
        $rows = $st->fetchAll();
        $st->closeCursor();
        return $rows;
    }
}


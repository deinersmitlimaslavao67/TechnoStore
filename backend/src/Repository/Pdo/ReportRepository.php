<?php

declare(strict_types=1);

namespace App\Repository\Pdo;

use App\Domain\Enum\OrderStatus;
use App\Domain\Enum\Role;

/**
 * Repositorio de consultas agregadas para los reportes administrativos.
 */
class ReportRepository extends BaseRepository
{
    private const PRECIO_EXPR = 'COALESCE(d.precio_unitario, pr.precio)';

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getOrdersByStatus(OrderStatus $status): array
    {
        return $this->fetchAll(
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
            [$status->value]
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getOrderDetailsByStatus(OrderStatus $status): array
    {
        return $this->fetchAll(
            'SELECT pe.id_pedido, pr.nombre AS producto, pr.marca, c.nombre AS categoria, d.cantidad,
                    ' . self::PRECIO_EXPR . ' AS precio_unitario,
                    d.cantidad * ' . self::PRECIO_EXPR . ' AS subtotal
               FROM pedido pe
               JOIN detalle_pedido d ON d.id_pedido = pe.id_pedido
               JOIN producto pr ON pr.id_producto = d.id_producto
               JOIN categoria c ON c.id_categoria = pr.id_categoria
              WHERE pe.estado = ?
              ORDER BY pe.id_pedido DESC, pr.nombre',
            [$status->value]
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getUsersWithOrders(): array
    {
        $cancelado = OrderStatus::Cancelado->value;
        $carrito = OrderStatus::Carrito->value;

        return $this->fetchAll(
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
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getUsersWithoutOrders(): array
    {
        $carrito = OrderStatus::Carrito->value;
        $cliente = Role::Cliente->value;

        return $this->fetchAll(
            'SELECT u.id_usuario, u.nombre, u.apellido, u.correo, u.telefono, u.direccion, u.fecha_registro,
                    IF(EXISTS (SELECT 1 FROM pedido c WHERE c.id_usuario = u.id_usuario AND c.estado = ?), "Sí", "No") AS carrito_abierto
               FROM usuario u
              WHERE u.rol = ? AND u.activo = TRUE
                AND NOT EXISTS (SELECT 1 FROM pedido pe WHERE pe.id_usuario = u.id_usuario AND pe.estado <> ?)
              ORDER BY u.fecha_registro DESC, u.id_usuario DESC',
            [$carrito, $cliente, $carrito]
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getMostPurchasedProducts(int $limit = 10): array
    {
        [$ventasSql, $purchasedValues] = $this->purchasedSalesSubquery();

        return $this->fetchAll(
            'SELECT pr.id_producto, pr.nombre, pr.marca, c.nombre AS categoria,
                    v.unidades AS unidades_vendidas, v.pedidos, v.ingresos, pr.stock,
                    IF(pr.activo, "Activo", "Eliminado") AS estado_producto
               FROM producto pr
               JOIN categoria c ON c.id_categoria = pr.id_categoria
               JOIN ' . $ventasSql . ' v ON v.id_producto = pr.id_producto
              ORDER BY v.unidades DESC, v.ingresos DESC, pr.nombre
              LIMIT ' . $limit,
            $purchasedValues
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getLeastPurchasedProducts(int $limit = 10): array
    {
        [$ventasSql, $purchasedValues] = $this->purchasedSalesSubquery();

        return $this->fetchAll(
            'SELECT pr.id_producto, pr.nombre, pr.marca, c.nombre AS categoria,
                    COALESCE(v.unidades, 0) AS unidades_vendidas,
                    COALESCE(v.pedidos, 0) AS pedidos,
                    COALESCE(v.ingresos, 0) AS ingresos,
                    pr.stock, "Activo" AS estado_producto
               FROM producto pr
               JOIN categoria c ON c.id_categoria = pr.id_categoria
               LEFT JOIN ' . $ventasSql . ' v ON v.id_producto = pr.id_producto
              WHERE pr.activo = TRUE
              ORDER BY unidades_vendidas ASC, pr.nombre
              LIMIT ' . $limit,
            $purchasedValues
        );
    }

    /**
     * @return array{0: string, 1: string[]}
     */
    private function purchasedSalesSubquery(): array
    {
        $purchasedValues = array_map(
            static fn(OrderStatus $status): string => $status->value,
            OrderStatus::purchasedCases()
        );
        $placeholders = implode(',', array_fill(0, count($purchasedValues), '?'));

        $sql = '(SELECT d.id_producto, SUM(d.cantidad) AS unidades, COUNT(DISTINCT d.id_pedido) AS pedidos,
                        SUM(d.cantidad * ' . self::PRECIO_EXPR . ') AS ingresos
                   FROM detalle_pedido d
                   JOIN pedido pe ON pe.id_pedido = d.id_pedido
                   JOIN producto pr ON pr.id_producto = d.id_producto
                  WHERE pe.estado IN (' . $placeholders . ')
                  GROUP BY d.id_producto)';

        return [$sql, $purchasedValues];
    }
}

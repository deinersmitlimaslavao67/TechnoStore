<?php

namespace App\Models;

use App\Domain\Enum\OrderStatus;
use PDO;
use Throwable;

/**
 * Modelo de pedidos y sus líneas de detalle.
 */
class Order
{
    public function __construct(private PDO $db)
    {
    }

    public function transaction(callable $callback): mixed
    {
        $this->db->beginTransaction();
        try {
            $result = $callback();
            $this->db->commit();
            return $result;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function listByUser(int $userId): array
    {
        return $this->fetchAll(
            'SELECT pe.id_pedido, pe.estado, pe.fecha_creacion, pe.fecha_compra, pe.metodo_pago,
                    pe.pais_envio, pe.ciudad_envio, pe.barrio_envio, pe.direccion_envio,
                    (SELECT COALESCE(SUM(d.cantidad * COALESCE(d.precio_unitario, pr.precio)), 0)
                       FROM detalle_pedido d
                       JOIN producto pr ON pr.id_producto = d.id_producto
                      WHERE d.id_pedido = pe.id_pedido) AS total
             FROM pedido pe
             WHERE pe.id_usuario = ?
             ORDER BY pe.fecha_creacion DESC, pe.id_pedido DESC',
            [$userId]
        );
    }

    public function listAllForAdmin(): array
    {
        return $this->fetchAll(
            'SELECT pe.id_pedido, pe.estado, pe.fecha_creacion, pe.fecha_compra, pe.metodo_pago,
                    pe.pais_envio, pe.ciudad_envio, pe.barrio_envio, pe.direccion_envio,
                    u.nombre, u.apellido, u.correo, u.telefono,
                    (SELECT COALESCE(SUM(d.cantidad * COALESCE(d.precio_unitario, pr.precio)), 0)
                       FROM detalle_pedido d
                       JOIN producto pr ON pr.id_producto = d.id_producto
                      WHERE d.id_pedido = pe.id_pedido) AS total
             FROM pedido pe
             JOIN usuario u ON u.id_usuario = pe.id_usuario
             WHERE pe.estado <> ?
             ORDER BY pe.fecha_creacion DESC, pe.id_pedido DESC',
            [OrderStatus::Carrito->value]
        );
    }

    public function belongsToUser(int $orderId, int $userId): bool
    {
        return $this->fetchOne(
            'SELECT 1 FROM pedido WHERE id_pedido = ? AND id_usuario = ?',
            [$orderId, $userId]
        ) !== null;
    }

    public function getDetailItems(int $orderId): array
    {
        return $this->fetchAll(
            'SELECT d.id_detalle, d.id_pedido, pr.id_producto, pr.nombre AS producto, pr.marca, d.cantidad,
                    COALESCE(d.precio_unitario, pr.precio) AS precio_unitario,
                    d.cantidad * COALESCE(d.precio_unitario, pr.precio) AS subtotal
             FROM detalle_pedido d
             JOIN producto pr ON pr.id_producto = d.id_producto
             WHERE d.id_pedido = ?
             ORDER BY d.id_detalle',
            [$orderId]
        );
    }

    public function findForUpdate(int $orderId, ?int $userId = null): ?array
    {
        if ($userId !== null) {
            return $this->fetchOne(
                'SELECT id_pedido, id_usuario, estado, metodo_pago
                 FROM pedido
                 WHERE id_pedido = ? AND id_usuario = ?
                 FOR UPDATE',
                [$orderId, $userId]
            );
        }

        return $this->fetchOne(
            'SELECT id_pedido, id_usuario, estado, metodo_pago
             FROM pedido
             WHERE id_pedido = ?
             FOR UPDATE',
            [$orderId]
        );
    }

    public function getItemsForUpdate(int $orderId): array
    {
        return $this->fetchAll(
            'SELECT d.id_producto, d.cantidad, p.nombre, p.stock
             FROM detalle_pedido d
             JOIN producto p ON p.id_producto = d.id_producto
             WHERE d.id_pedido = ?
             FOR UPDATE',
            [$orderId]
        );
    }

    public function deductProductStock(int $productId, int $quantity): void
    {
        $this->execute(
            'UPDATE producto SET stock = stock - ? WHERE id_producto = ?',
            [$quantity, $productId]
        );
    }

    public function restoreStockForOrder(int $orderId): void
    {
        $this->execute(
            'UPDATE producto p
             JOIN detalle_pedido d ON d.id_producto = p.id_producto
             SET p.stock = p.stock + d.cantidad
             WHERE d.id_pedido = ?',
            [$orderId]
        );
    }

    public function freezeItemPrices(int $orderId): void
    {
        $this->execute(
            'UPDATE detalle_pedido d
             JOIN producto p ON p.id_producto = d.id_producto
             SET d.precio_unitario = p.precio
             WHERE d.id_pedido = ?',
            [$orderId]
        );
    }

    public function markConfirmed(
        int $orderId,
        string $estado,
        string $metodoPago,
        string $direccion,
        string $pais,
        string $ciudad,
        string $barrio
    ): void {
        $this->execute(
            'UPDATE pedido
             SET estado = ?, fecha_compra = NOW(), metodo_pago = ?,
                 direccion_envio = ?, pais_envio = ?, ciudad_envio = ?, barrio_envio = ?
             WHERE id_pedido = ?',
            [$estado, $metodoPago, $direccion, $pais, $ciudad, $barrio, $orderId]
        );
    }

    public function updateStatus(int $orderId, string $estado): void
    {
        $this->execute(
            'UPDATE pedido SET estado = ? WHERE id_pedido = ?',
            [$estado, $orderId]
        );
    }

    public function calculateTotal(int $orderId): float
    {
        $row = $this->fetchOne(
            'SELECT COALESCE(SUM(cantidad * precio_unitario), 0) AS t
             FROM detalle_pedido
             WHERE id_pedido = ?',
            [$orderId]
        );

        return (float) ($row['t'] ?? 0);
    }

    private function fetchAll(string $sql, array $params = []): array
    {
        $st = $this->db->prepare($sql);
        $st->execute($params);
        $rows = $st->columnCount() ? $st->fetchAll() : [];
        $st->closeCursor();
        return $rows;
    }

    private function fetchOne(string $sql, array $params = []): ?array
    {
        $rows = $this->fetchAll($sql, $params);
        return $rows[0] ?? null;
    }

    private function execute(string $sql, array $params = []): void
    {
        $st = $this->db->prepare($sql);
        $st->execute($params);
        $st->closeCursor();
    }
}

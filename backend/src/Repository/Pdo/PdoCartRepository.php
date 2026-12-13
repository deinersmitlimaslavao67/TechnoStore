<?php

declare(strict_types=1);

namespace App\Repository\Pdo;

use App\Domain\Enum\OrderStatus;
use App\Repository\Contract\CartRepositoryInterface;

/**
 * Implementación PDO del repositorio de carrito de compras.
 */
class PdoCartRepository extends BaseRepository implements CartRepositoryInterface
{
    public function findActiveCartId(int $userId): ?int
    {
        $row = $this->fetchOne(
            'SELECT id_pedido
             FROM pedido
             WHERE id_usuario = ? AND estado = ?
             ORDER BY id_pedido DESC
             LIMIT 1',
            [$userId, OrderStatus::Carrito->value]
        );

        return $row ? (int) $row['id_pedido'] : null;
    }

    public function getItems(int $userId): array
    {
        return $this->fetchAll(
            'SELECT d.id_detalle, p.id_producto, p.nombre, p.marca, p.imagen_url, c.nombre AS categoria,
                    p.precio, p.stock, d.cantidad, (d.cantidad * p.precio) AS subtotal
             FROM pedido pe
             JOIN detalle_pedido d ON d.id_pedido = pe.id_pedido
             JOIN producto p ON p.id_producto = d.id_producto
             JOIN categoria c ON c.id_categoria = p.id_categoria
             WHERE pe.id_usuario = ? AND pe.estado = ?
             ORDER BY d.id_detalle',
            [$userId, OrderStatus::Carrito->value]
        );
    }

    public function getShippingAddress(int $userId): array
    {
        $row = $this->fetchOne(
            'SELECT direccion, pais, ciudad, barrio FROM usuario WHERE id_usuario = ?',
            [$userId]
        ) ?? [];

        return [
            'direccion' => (string) ($row['direccion'] ?? ''),
            'pais'      => (string) ($row['pais'] ?? ''),
            'ciudad'    => (string) ($row['ciudad'] ?? ''),
            'barrio'    => (string) ($row['barrio'] ?? ''),
        ];
    }

    public function addItem(int $userId, int $productId, int $quantity): void
    {
        $this->execute('CALL sp_agregar_al_carrito(?,?,?)', [$userId, $productId, $quantity]);
    }

    public function findActiveProductStock(int $productId): ?int
    {
        $row = $this->fetchOne(
            'SELECT stock FROM producto WHERE id_producto = ? AND activo = TRUE',
            [$productId]
        );

        return $row ? (int) $row['stock'] : null;
    }

    public function updateItemQuantity(int $cartId, int $productId, int $quantity): void
    {
        $this->execute(
            'UPDATE detalle_pedido SET cantidad = ? WHERE id_pedido = ? AND id_producto = ?',
            [$quantity, $cartId, $productId]
        );
    }

    public function removeItem(int $cartId, int $productId): void
    {
        $this->execute(
            'DELETE FROM detalle_pedido WHERE id_pedido = ? AND id_producto = ?',
            [$cartId, $productId]
        );
    }

    public function clear(int $userId): void
    {
        $cartId = $this->findActiveCartId($userId);
        if ($cartId === null) {
            return;
        }

        $this->execute('DELETE FROM detalle_pedido WHERE id_pedido = ?', [$cartId]);
    }
}

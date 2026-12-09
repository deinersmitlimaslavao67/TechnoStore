<?php

namespace App\Models;

use App\Domain\Enum\OrderStatus;
use PDO;
use RuntimeException;

/**
 * Modelo de carrito de compras (pedido en estado CARRITO y sus ítems).
 */
class Cart
{
    public function __construct(private PDO $db)
    {
    }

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

    /**
     * @return array{direccion: string, pais: string, ciudad: string, barrio: string}
     */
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
        $this->execute('CALL sp_agregar_al_carrito(?,?,?)', [$userId, $productId, max(1, $quantity)]);
    }

    public function updateItemQuantity(int $userId, int $productId, int $quantity): void
    {
        $cartId = $this->findActiveCartId($userId);
        if (!$cartId) {
            throw new RuntimeException('Tu carrito está vacío', 400);
        }

        if ($quantity <= 0) {
            $this->execute(
                'DELETE FROM detalle_pedido WHERE id_pedido = ? AND id_producto = ?',
                [$cartId, $productId]
            );
            return;
        }

        $product = $this->fetchOne(
            'SELECT stock FROM producto WHERE id_producto = ? AND activo = TRUE',
            [$productId]
        );
        if (!$product) {
            throw new RuntimeException('El producto ya no está disponible', 400);
        }

        $stock = (int) $product['stock'];
        if ($quantity > $stock) {
            throw new RuntimeException("Solo hay $stock unidades disponibles", 400);
        }

        $this->execute(
            'UPDATE detalle_pedido SET cantidad = ? WHERE id_pedido = ? AND id_producto = ?',
            [$quantity, $cartId, $productId]
        );
    }

    public function clear(int $userId): void
    {
        $cartId = $this->findActiveCartId($userId);
        if (!$cartId) {
            return;
        }

        $this->execute('DELETE FROM detalle_pedido WHERE id_pedido = ?', [$cartId]);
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

<?php

declare(strict_types=1);

namespace App\Repository\Pdo;

use App\Infrastructure\Mail\Template\OrderMailDto;
use App\Repository\Contract\OrderNotificationRepositoryInterface;

/**
 * Repositorio PDO que recupera los datos completos de un pedido para notificación por correo.
 */
class PdoOrderNotificationRepository extends BaseRepository implements OrderNotificationRepositoryInterface
{
    public function findOrderMailDto(int $orderId, string $defaultStoreName): ?OrderMailDto
    {
        $p = $this->fetchOne(
            'SELECT pe.id_pedido, pe.estado, pe.metodo_pago, pe.pais_envio, pe.ciudad_envio, pe.barrio_envio, pe.direccion_envio, u.nombre, u.correo
             FROM pedido pe JOIN usuario u ON u.id_usuario = pe.id_usuario
             WHERE pe.id_pedido = ?',
            [$orderId]
        );

        if (!$p || !filter_var((string) ($p['correo'] ?? ''), FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        $rawItems = $this->fetchAll(
            'SELECT pr.nombre, d.cantidad, COALESCE(d.precio_unitario, pr.precio) AS precio
             FROM detalle_pedido d JOIN producto pr ON pr.id_producto = d.id_producto
             WHERE d.id_pedido = ? ORDER BY d.id_detalle',
            [$orderId]
        );

        $items = array_map(static fn(array $row): array => [
            'nombre'   => (string) $row['nombre'],
            'cantidad' => (int) $row['cantidad'],
            'precio'   => (float) $row['precio'],
        ], $rawItems);

        $storeRow = $this->fetchOne(
            'SELECT nombre_tienda FROM personalizacion_tienda ORDER BY id_personalizacion DESC LIMIT 1'
        );
        $storeName = (string) ($storeRow['nombre_tienda'] ?? $defaultStoreName);

        $address = implode(', ', array_filter([
            (string) ($p['direccion_envio'] ?? ''),
            (string) ($p['barrio_envio'] ?? ''),
            (string) ($p['ciudad_envio'] ?? ''),
            (string) ($p['pais_envio'] ?? ''),
        ]));

        return new OrderMailDto(
            orderId: (int) $p['id_pedido'],
            status: (string) $p['estado'],
            customerName: (string) $p['nombre'],
            customerEmail: (string) $p['correo'],
            paymentMethod: (string) $p['metodo_pago'],
            shippingAddress: $address,
            storeName: $storeName,
            items: $items
        );
    }
}

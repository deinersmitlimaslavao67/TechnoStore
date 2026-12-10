<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Infrastructure\Mail\MailerInterface as TransportMailerInterface;
use App\Infrastructure\Mail\Template\OrderMailDto;
use App\Infrastructure\Mail\Template\OrderMailTemplate;
use App\Infrastructure\Mail\Template\PasswordResetMailDto;
use App\Infrastructure\Mail\Template\PasswordResetMailTemplate;
use PDO;
use Throwable;

/**
 * Servicio instanciable de notificaciones por correo usando transporte desacoplado y plantillas DTO.
 */
class MailerService implements MailerInterface, OrderNotifierInterface
{
    private Config $config;
    private OrderMailTemplate $orderTemplate;
    private PasswordResetMailTemplate $resetTemplate;

    public function __construct(
        private PDO $db,
        private TransportMailerInterface $transport,
        ?Config $config = null,
        ?OrderMailTemplate $orderTemplate = null,
        ?PasswordResetMailTemplate $resetTemplate = null
    ) {
        $this->config        = $config ?? Config::fromEnv();
        $this->orderTemplate = $orderTemplate ?? new OrderMailTemplate();
        $this->resetTemplate = $resetTemplate ?? new PasswordResetMailTemplate();
    }

    public function sendPasswordReset(string $correo, string $nombre, string $url): bool
    {
        $message = $this->resetTemplate->render(new PasswordResetMailDto(
            email: $correo,
            customerName: $nombre,
            resetUrl: $url,
            appName: $this->config->mailFromName
        ));

        return $this->transport->send($message);
    }

    /**
     * Envía al correo registrado del cliente el estado actual del pedido.
     * NUNCA lanza excepciones: si el correo falla, el cambio de estado ya quedó guardado.
     */
    public function notifyOrder(int $idPedido): bool
    {
        try {
            $p = $this->fetchRows(
                'SELECT pe.id_pedido, pe.estado, pe.metodo_pago, pe.pais_envio, pe.ciudad_envio, pe.barrio_envio, pe.direccion_envio, u.nombre, u.correo
                 FROM pedido pe JOIN usuario u ON u.id_usuario = pe.id_usuario
                 WHERE pe.id_pedido = ?',
                [$idPedido]
            )[0] ?? null;

            if (!$p || !filter_var($p['correo'], FILTER_VALIDATE_EMAIL)) {
                return false;
            }

            $rawItems = $this->fetchRows(
                'SELECT pr.nombre, d.cantidad, COALESCE(d.precio_unitario, pr.precio) AS precio
                 FROM detalle_pedido d JOIN producto pr ON pr.id_producto = d.id_producto
                 WHERE d.id_pedido = ? ORDER BY d.id_detalle',
                [$idPedido]
            );
            $items = array_map(static fn(array $row): array => [
                'nombre'   => (string) $row['nombre'],
                'cantidad' => (int) $row['cantidad'],
                'precio'   => (float) $row['precio'],
            ], $rawItems);

            $tienda = (string) ($this->fetchRows(
                'SELECT nombre_tienda FROM personalizacion_tienda ORDER BY id_personalizacion DESC LIMIT 1'
            )[0]['nombre_tienda'] ?? $this->config->mailFromName);

            $direccion = implode(', ', array_filter([
                $p['direccion_envio'] ?? '',
                $p['barrio_envio'] ?? '',
                $p['ciudad_envio'] ?? '',
                $p['pais_envio'] ?? '',
            ]));

            $message = $this->orderTemplate->render(new OrderMailDto(
                orderId: (int) $p['id_pedido'],
                status: (string) $p['estado'],
                customerName: (string) $p['nombre'],
                customerEmail: (string) $p['correo'],
                paymentMethod: (string) $p['metodo_pago'],
                shippingAddress: $direccion,
                storeName: $tienda,
                items: $items
            ));

            if ($message === null) {
                return false;
            }

            return $this->transport->send($message);
        } catch (Throwable $e) {
            error_log('[notificarPedido] pedido ' . $idPedido . ': ' . $e->getMessage());
            return false;
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fetchRows(string $sql, array $params = []): array
    {
        $st = $this->db->prepare($sql);
        $st->execute($params);
        $rows = $st->columnCount() ? $st->fetchAll() : [];
        $st->closeCursor();

        return $rows;
    }
}

<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Domain\Enum\OrderStatus;
use PDO;
use PHPMailer\PHPMailer\PHPMailer;
use Throwable;

/**
 * Servicio instanciable de envío de correos electrónicos (pedidos y recuperación de contraseña).
 */
class MailerService implements MailerInterface
{
    private Config $config;

    public function __construct(private PDO $db, ?Config $config = null)
    {
        $this->config = $config ?? Config::fromEnv();
    }

    /**
     * @return array{0: string, 1: string, 2: string}|null
     */
    private function statusMetadata(string $status): ?array
    {
        return match (OrderStatus::tryFrom($status)) {
            OrderStatus::Pendiente => ['Pedido recibido',  '#B45309', 'Recibimos tu pedido y lo estamos revisando. Te avisaremos cuando confirmemos el pago.'],
            OrderStatus::Pagado    => ['Pago confirmado',  '#15803D', 'Confirmamos el pago de tu pedido. En breve lo prepararemos para el envío.'],
            OrderStatus::Enviado   => ['Pedido enviado',   '#1D4ED8', 'Tu pedido va en camino a la dirección de envío indicada.'],
            OrderStatus::Entregado => ['Pedido entregado', '#15803D', '¡Tu pedido fue entregado! Gracias por comprar con nosotros.'],
            OrderStatus::Cancelado => ['Pedido cancelado', '#B91C1C', 'Tu pedido fue cancelado. Si no lo solicitaste tú, comunícate con la tienda.'],
            default => null,
        };
    }

    private function h(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    private function cop(mixed $amount): string
    {
        return '$' . number_format((float) $amount, 0, ',', '.');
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

    private function isSmtpConfigured(string $context): bool
    {
        if (!$this->config->mailEnabled) {
            error_log("[$context] El correo está desactivado; configura MAIL_ENABLED y las credenciales SMTP.");
            return false;
        }
        if (!class_exists(PHPMailer::class)) {
            error_log("[$context] PHPMailer no está instalado; ejecuta composer install.");
            return false;
        }
        if (
            $this->config->mailHost === '' || $this->config->mailPort < 1 || $this->config->mailPort > 65535
            || $this->config->mailUser === '' || $this->config->mailPass === '' || $this->config->mailFrom === ''
        ) {
            error_log("[$context] Configuración SMTP incompleta o inválida; revisa MAIL_HOST, MAIL_PORT, MAIL_USER, MAIL_PASS y MAIL_FROM.");
            return false;
        }
        if (!in_array($this->config->mailEncryption, ['tls', 'ssl'], true)) {
            error_log("[$context] MAIL_ENCRYPTION debe ser tls o ssl.");
            return false;
        }
        return true;
    }

    private function createConfiguredMailer(string $senderName): PHPMailer
    {
        $m = new PHPMailer(true);
        $m->isSMTP();
        $m->Host       = $this->config->mailHost;
        $m->SMTPAuth   = true;
        $m->Username   = $this->config->mailUser;
        $m->Password   = $this->config->mailPass;
        $m->SMTPSecure = $this->config->mailEncryption === 'ssl' ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
        $m->Port       = $this->config->mailPort;
        $m->Timeout    = 10;
        $m->CharSet    = 'UTF-8';
        $m->setFrom($this->config->mailFrom, $senderName !== '' ? $senderName : $this->config->mailFromName);
        return $m;
    }

    public function sendPasswordRecovery(string $correo, string $nombre, string $url): bool
    {
        if (!$this->config->mailEnabled) {
            error_log('[enviarRecuperacionPassword] El correo está desactivado; configura MAIL_ENABLED y las credenciales SMTP.');
            return false;
        }
        if (!class_exists(PHPMailer::class)) {
            error_log('[enviarRecuperacionPassword] PHPMailer no está instalado; ejecuta composer install.');
            return false;
        }

        try {
            $m = $this->createConfiguredMailer($this->config->mailFromName);
            $m->addAddress($correo, $nombre);
            $m->isHTML(true);
            $m->Subject = 'Restablece tu contraseña - ' . $this->config->mailFromName;
            $m->Body = '<div style="font-family:Arial,sans-serif;max-width:560px;margin:auto;color:#111827">'
                . '<h2>Restablece tu contraseña</h2><p>Hola ' . $this->h($nombre) . ', recibimos una solicitud para cambiar la contraseña de tu cuenta.</p>'
                . '<p><a href="' . $this->h($url) . '" style="display:inline-block;padding:12px 18px;background:#1f4e79;color:#fff;text-decoration:none;border-radius:6px">Crear nueva contraseña</a></p>'
                . '<p>El enlace vence en 60 minutos y solo puede usarse una vez. Si no solicitaste este cambio, ignora este mensaje.</p>'
                . '<p>Si el botón no funciona, copia este enlace en tu navegador:<br>' . $this->h($url) . '</p></div>';
            $m->AltBody = "Hola $nombre. Restablece tu contraseña en: $url. El enlace vence en 60 minutos y solo puede usarse una vez.";
            return $m->send();
        } catch (Throwable $e) {
            error_log('[enviarRecuperacionPassword] ' . $e->getMessage());
            return false;
        }
    }

    public function sendPasswordReset(string $correo, string $nombre, string $url): bool
    {
        if (!$this->isSmtpConfigured('enviarRestablecimientoContrasena')) {
            return false;
        }

        try {
            $m = $this->createConfiguredMailer($this->config->mailFromName);
            $m->addAddress($correo, $nombre);
            $m->isHTML(true);
            $m->Subject = 'Restablece tu contraseña de ' . $this->config->mailFromName;
            $m->Body = '<div style="font-family:Arial,sans-serif;max-width:560px;margin:auto;padding:24px;color:#172033">'
                . '<h2>Restablece tu contraseña</h2><p>Hola ' . $this->h($nombre) . ',</p>'
                . '<p>Recibimos una solicitud para cambiar la contraseña de tu cuenta.</p>'
                . '<p><a href="' . $this->h($url) . '" style="display:inline-block;padding:12px 18px;background:#1f4e79;color:#fff;text-decoration:none;border-radius:6px">Crear nueva contraseña</a></p>'
                . '<p>El enlace vence en una hora y solo puede utilizarse una vez. Si no solicitaste este cambio, ignora este correo.</p>'
                . '</div>';
            $m->AltBody = "Hola $nombre. Restablece tu contraseña en $url. El enlace vence en una hora.";
            return $m->send();
        } catch (Throwable $e) {
            error_log('[enviarRestablecimientoContrasena] Error SMTP: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Envía al correo registrado del cliente el estado actual del pedido.
     * NUNCA lanza excepciones: si el correo falla, el cambio de estado ya quedó guardado.
     */
    public function notifyOrder(int $idPedido): bool
    {
        if (!$this->isSmtpConfigured('notificarPedido')) {
            return false;
        }

        try {
            $p = $this->fetchRows(
                'SELECT pe.id_pedido, pe.estado, pe.metodo_pago, pe.pais_envio, pe.ciudad_envio, pe.barrio_envio, pe.direccion_envio, u.nombre, u.correo
                 FROM pedido pe JOIN usuario u ON u.id_usuario = pe.id_usuario
                 WHERE pe.id_pedido = ?',
                [$idPedido]
            )[0] ?? null;

            $meta = $p ? $this->statusMetadata((string) $p['estado']) : null;
            if (!$p || $meta === null || !filter_var($p['correo'], FILTER_VALIDATE_EMAIL)) {
                return false;
            }

            $items = $this->fetchRows(
                'SELECT pr.nombre, d.cantidad, COALESCE(d.precio_unitario, pr.precio) AS precio
                 FROM detalle_pedido d JOIN producto pr ON pr.id_producto = d.id_producto
                 WHERE d.id_pedido = ? ORDER BY d.id_detalle',
                [$idPedido]
            );
            $tienda = $this->fetchRows('SELECT nombre_tienda FROM personalizacion_tienda ORDER BY id_personalizacion DESC LIMIT 1')[0]['nombre_tienda'] ?? $this->config->mailFromName;

            [$titulo, $color, $mensaje] = $meta;
            $total = 0;
            $filas = '';
            foreach ($items as $i) {
                $sub = $i['cantidad'] * $i['precio'];
                $total += $sub;
                $filas .= '<tr><td style="padding:6px 0">' . $this->h($i['nombre']) . ' × ' . (int) $i['cantidad'] . '</td>'
                    . '<td style="padding:6px 0;text-align:right">' . $this->cop($sub) . '</td></tr>';
            }

            $direccion = implode(', ', array_filter([
                $p['direccion_envio'] ?? '',
                $p['barrio_envio'] ?? '',
                $p['ciudad_envio'] ?? '',
                $p['pais_envio'] ?? '',
            ]));

            $html = '<div style="font-family:Arial,sans-serif;max-width:560px;margin:auto;border:1px solid #e5e7eb;border-radius:8px;overflow:hidden">'
                . '<div style="background:' . $color . ';color:#fff;padding:18px 24px"><h2 style="margin:0">' . $this->h($titulo) . '</h2>'
                . '<div style="opacity:.9">Pedido #' . (int) $p['id_pedido'] . '</div></div>'
                . '<div style="padding:24px;color:#111827">'
                . '<p>Hola ' . $this->h($p['nombre']) . ',</p><p>' . $this->h($mensaje) . '</p>'
                . '<table style="width:100%;border-collapse:collapse;border-top:1px solid #e5e7eb;margin-top:12px">' . $filas
                . '<tr><td style="padding:10px 0;border-top:1px solid #e5e7eb"><b>Total</b></td>'
                . '<td style="padding:10px 0;border-top:1px solid #e5e7eb;text-align:right"><b>' . $this->cop($total) . '</b></td></tr></table>'
                . '<p style="font-size:14px;color:#4b5563">Dirección de envío: ' . $this->h($direccion ?: '—') . '<br>'
                . 'Método de pago: ' . $this->h((string) $p['metodo_pago']) . '</p></div>'
                . '<div style="background:#f9fafb;padding:12px 24px;font-size:12px;color:#6b7280">' . $this->h($tienda) . '</div></div>';

            $m = $this->createConfiguredMailer((string) $tienda);
            $m->addAddress($p['correo'], $p['nombre'] . '');
            $m->isHTML(true);
            $m->Subject = "$titulo - Pedido #{$p['id_pedido']}";
            $m->Body    = $html;
            $m->AltBody = "Hola {$p['nombre']}, $titulo (Pedido #{$p['id_pedido']}). $mensaje Total: " . $this->cop($total);
            return $m->send();
        } catch (Throwable $e) {
            error_log('[notificarPedido] pedido ' . $idPedido . ': ' . $e->getMessage());
            return false;
        }
    }
}

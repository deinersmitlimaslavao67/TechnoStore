<?php

namespace App\Services;

use App\Core\Database;
use PDO;
use PHPMailer\PHPMailer\PHPMailer;
use RuntimeException;
use Throwable;

/**
 * Servicio de envío de correos electrónicos (pedidos y recuperación de contraseña).
 */
class MailerService
{
    private const ESTADOS_PEDIDO = [
        'PENDIENTE' => ['Pedido recibido',  '#B45309', 'Recibimos tu pedido y lo estamos revisando. Te avisaremos cuando confirmemos el pago.'],
        'PAGADO'    => ['Pago confirmado',  '#15803D', 'Confirmamos el pago de tu pedido. En breve lo prepararemos para el envío.'],
        'ENVIADO'   => ['Pedido enviado',   '#1D4ED8', 'Tu pedido va en camino a la dirección de envío indicada.'],
        'ENTREGADO' => ['Pedido entregado', '#15803D', '¡Tu pedido fue entregado! Gracias por comprar con nosotros.'],
        'CANCELADO' => ['Pedido cancelado', '#B91C1C', 'Tu pedido fue cancelado. Si no lo solicitaste tú, comunícate con la tienda.'],
    ];

    private static function h(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    private static function cop(mixed $amount): string
    {
        return '$' . number_format((float) $amount, 0, ',', '.');
    }

    private static function query(string $sql, array $params = []): array
    {
        $pdo = Database::getConnection();
        if (!($pdo instanceof PDO)) {
            throw new RuntimeException('No hay conexión disponible con la base de datos.');
        }
        $st = $pdo->prepare($sql);
        $st->execute($params);
        $rows = $st->columnCount() ? $st->fetchAll() : [];
        $st->closeCursor();
        return $rows;
    }

    private static function isSmtpConfigured(string $context): bool
    {
        if (!defined('MAIL_ENABLED') || !MAIL_ENABLED) {
            error_log("[$context] El correo está desactivado; configura MAIL_ENABLED y las credenciales SMTP.");
            return false;
        }
        if (!class_exists(PHPMailer::class)) {
            error_log("[$context] PHPMailer no está instalado; ejecuta composer install.");
            return false;
        }
        if (
            MAIL_HOST === '' || MAIL_PORT < 1 || MAIL_PORT > 65535
            || MAIL_USER === '' || MAIL_PASS === '' || MAIL_FROM === ''
        ) {
            error_log("[$context] Configuración SMTP incompleta o inválida; revisa MAIL_HOST, MAIL_PORT, MAIL_USER, MAIL_PASS y MAIL_FROM.");
            return false;
        }
        if (!in_array(MAIL_ENCRYPTION, ['tls', 'ssl'], true)) {
            error_log("[$context] MAIL_ENCRYPTION debe ser tls o ssl.");
            return false;
        }
        return true;
    }

    private static function createConfiguredMailer(string $senderName): PHPMailer
    {
        $m = new PHPMailer(true);
        $m->isSMTP();
        $m->Host       = MAIL_HOST;
        $m->SMTPAuth   = true;
        $m->Username   = MAIL_USER;
        $m->Password   = MAIL_PASS;
        $m->SMTPSecure = MAIL_ENCRYPTION === 'ssl' ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
        $m->Port       = MAIL_PORT;
        $m->Timeout    = 10;
        $m->CharSet    = 'UTF-8';
        $m->setFrom(MAIL_FROM, $senderName !== '' ? $senderName : MAIL_FROM_NAME);
        return $m;
    }

    public static function sendPasswordRecovery(string $correo, string $nombre, string $url): bool
    {
        if (!defined('MAIL_ENABLED') || !MAIL_ENABLED) {
            error_log('[enviarRecuperacionPassword] El correo está desactivado; configura MAIL_ENABLED y las credenciales SMTP.');
            return false;
        }
        if (!class_exists(PHPMailer::class)) {
            error_log('[enviarRecuperacionPassword] PHPMailer no está instalado; ejecuta composer install.');
            return false;
        }

        try {
            $m = self::createConfiguredMailer(MAIL_FROM_NAME);
            $m->addAddress($correo, $nombre);
            $m->isHTML(true);
            $m->Subject = 'Restablece tu contraseña - ' . MAIL_FROM_NAME;
            $m->Body = '<div style="font-family:Arial,sans-serif;max-width:560px;margin:auto;color:#111827">'
                . '<h2>Restablece tu contraseña</h2><p>Hola ' . self::h($nombre) . ', recibimos una solicitud para cambiar la contraseña de tu cuenta.</p>'
                . '<p><a href="' . self::h($url) . '" style="display:inline-block;padding:12px 18px;background:#1f4e79;color:#fff;text-decoration:none;border-radius:6px">Crear nueva contraseña</a></p>'
                . '<p>El enlace vence en 60 minutos y solo puede usarse una vez. Si no solicitaste este cambio, ignora este mensaje.</p>'
                . '<p>Si el botón no funciona, copia este enlace en tu navegador:<br>' . self::h($url) . '</p></div>';
            $m->AltBody = "Hola $nombre. Restablece tu contraseña en: $url. El enlace vence en 60 minutos y solo puede usarse una vez.";
            return $m->send();
        } catch (Throwable $e) {
            error_log('[enviarRecuperacionPassword] ' . $e->getMessage());
            return false;
        }
    }

    public static function sendPasswordReset(string $correo, string $nombre, string $url): bool
    {
        if (!self::isSmtpConfigured('enviarRestablecimientoContrasena')) {
            return false;
        }

        try {
            $m = self::createConfiguredMailer(MAIL_FROM_NAME);
            $m->addAddress($correo, $nombre);
            $m->isHTML(true);
            $m->Subject = 'Restablece tu contraseña de ' . MAIL_FROM_NAME;
            $m->Body = '<div style="font-family:Arial,sans-serif;max-width:560px;margin:auto;padding:24px;color:#172033">'
                . '<h2>Restablece tu contraseña</h2><p>Hola ' . self::h($nombre) . ',</p>'
                . '<p>Recibimos una solicitud para cambiar la contraseña de tu cuenta.</p>'
                . '<p><a href="' . self::h($url) . '" style="display:inline-block;padding:12px 18px;background:#1f4e79;color:#fff;text-decoration:none;border-radius:6px">Crear nueva contraseña</a></p>'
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
    public static function notifyOrder(int $idPedido): bool
    {
        if (!self::isSmtpConfigured('notificarPedido')) {
            return false;
        }

        try {
            $p = self::query(
                'SELECT pe.id_pedido, pe.estado, pe.metodo_pago, pe.pais_envio, pe.ciudad_envio, pe.barrio_envio, pe.direccion_envio, u.nombre, u.correo
                 FROM pedido pe JOIN usuario u ON u.id_usuario = pe.id_usuario
                 WHERE pe.id_pedido = ?',
                [$idPedido]
            )[0] ?? null;

            if (!$p || !isset(self::ESTADOS_PEDIDO[$p['estado']]) || !filter_var($p['correo'], FILTER_VALIDATE_EMAIL)) {
                return false;
            }

            $items = self::query(
                'SELECT pr.nombre, d.cantidad, COALESCE(d.precio_unitario, pr.precio) AS precio
                 FROM detalle_pedido d JOIN producto pr ON pr.id_producto = d.id_producto
                 WHERE d.id_pedido = ? ORDER BY d.id_detalle',
                [$idPedido]
            );
            $tienda = self::query('SELECT nombre_tienda FROM personalizacion_tienda ORDER BY id_personalizacion DESC LIMIT 1')[0]['nombre_tienda'] ?? MAIL_FROM_NAME;

            [$titulo, $color, $mensaje] = self::ESTADOS_PEDIDO[$p['estado']];
            $total = 0;
            $filas = '';
            foreach ($items as $i) {
                $sub = $i['cantidad'] * $i['precio'];
                $total += $sub;
                $filas .= '<tr><td style="padding:6px 0">' . self::h($i['nombre']) . ' × ' . (int) $i['cantidad'] . '</td>'
                    . '<td style="padding:6px 0;text-align:right">' . self::cop($sub) . '</td></tr>';
            }

            $direccion = implode(', ', array_filter([
                $p['direccion_envio'] ?? '',
                $p['barrio_envio'] ?? '',
                $p['ciudad_envio'] ?? '',
                $p['pais_envio'] ?? '',
            ]));

            $html = '<div style="font-family:Arial,sans-serif;max-width:560px;margin:auto;border:1px solid #e5e7eb;border-radius:8px;overflow:hidden">'
                . '<div style="background:' . $color . ';color:#fff;padding:18px 24px"><h2 style="margin:0">' . self::h($titulo) . '</h2>'
                . '<div style="opacity:.9">Pedido #' . (int) $p['id_pedido'] . '</div></div>'
                . '<div style="padding:24px;color:#111827">'
                . '<p>Hola ' . self::h($p['nombre']) . ',</p><p>' . self::h($mensaje) . '</p>'
                . '<table style="width:100%;border-collapse:collapse;border-top:1px solid #e5e7eb;margin-top:12px">' . $filas
                . '<tr><td style="padding:10px 0;border-top:1px solid #e5e7eb"><b>Total</b></td>'
                . '<td style="padding:10px 0;border-top:1px solid #e5e7eb;text-align:right"><b>' . self::cop($total) . '</b></td></tr></table>'
                . '<p style="font-size:14px;color:#4b5563">Dirección de envío: ' . self::h($direccion ?: '—') . '<br>'
                . 'Método de pago: ' . self::h((string) $p['metodo_pago']) . '</p></div>'
                . '<div style="background:#f9fafb;padding:12px 24px;font-size:12px;color:#6b7280">' . self::h($tienda) . '</div></div>';

            $m = self::createConfiguredMailer((string) $tienda);
            $m->addAddress($p['correo'], $p['nombre'] . '');
            $m->isHTML(true);
            $m->Subject = "$titulo - Pedido #{$p['id_pedido']}";
            $m->Body    = $html;
            $m->AltBody = "Hola {$p['nombre']}, $titulo (Pedido #{$p['id_pedido']}). $mensaje Total: " . self::cop($total);
            return $m->send();
        } catch (Throwable $e) {
            error_log('[notificarPedido] pedido ' . $idPedido . ': ' . $e->getMessage());
            return false;
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Infrastructure\Mail\Template;

use App\Domain\Enum\OrderStatus;
use App\Infrastructure\Mail\MailMessage;

/**
 * Plantilla de correo para notificaciones de estado de pedido.
 */
final class OrderMailTemplate
{
    public function render(OrderMailDto $dto): ?MailMessage
    {
        $meta = $this->statusMetadata($dto->status);
        if ($meta === null) {
            return null;
        }

        [$titulo, $color, $mensaje] = $meta;
        $total = 0.0;
        $filas = '';
        foreach ($dto->items as $item) {
            $sub = $item['cantidad'] * $item['precio'];
            $total += $sub;
            $filas .= '<tr><td style="padding:6px 0">' . $this->h($item['nombre']) . ' × ' . (int) $item['cantidad'] . '</td>'
                . '<td style="padding:6px 0;text-align:right">' . $this->cop($sub) . '</td></tr>';
        }

        $html = '<div style="font-family:Arial,sans-serif;max-width:560px;margin:auto;border:1px solid #e5e7eb;border-radius:8px;overflow:hidden">'
            . '<div style="background:' . $color . ';color:#fff;padding:18px 24px"><h2 style="margin:0">' . $this->h($titulo) . '</h2>'
            . '<div style="opacity:.9">Pedido #' . $dto->orderId . '</div></div>'
            . '<div style="padding:24px;color:#111827">'
            . '<p>Hola ' . $this->h($dto->customerName) . ',</p><p>' . $this->h($mensaje) . '</p>'
            . '<table style="width:100%;border-collapse:collapse;border-top:1px solid #e5e7eb;margin-top:12px">' . $filas
            . '<tr><td style="padding:10px 0;border-top:1px solid #e5e7eb"><b>Total</b></td>'
            . '<td style="padding:10px 0;border-top:1px solid #e5e7eb;text-align:right"><b>' . $this->cop($total) . '</b></td></tr></table>'
            . '<p style="font-size:14px;color:#4b5563">Dirección de envío: ' . $this->h($dto->shippingAddress !== '' ? $dto->shippingAddress : '—') . '<br>'
            . 'Método de pago: ' . $this->h($dto->paymentMethod) . '</p></div>'
            . '<div style="background:#f9fafb;padding:12px 24px;font-size:12px;color:#6b7280">' . $this->h($dto->storeName) . '</div></div>';

        return new MailMessage(
            toEmail: $dto->customerEmail,
            toName: $dto->customerName,
            subject: "$titulo - Pedido #{$dto->orderId}",
            htmlBody: $html,
            textBody: "Hola {$dto->customerName}, $titulo (Pedido #{$dto->orderId}). $mensaje Total: " . $this->cop($total),
            fromName: $dto->storeName
        );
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
}

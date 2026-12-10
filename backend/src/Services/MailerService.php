<?php

declare(strict_types=1);

namespace App\Services;

use App\Services\Contract\NotificationServiceInterface;
use App\Services\Contract\OrderNotifierInterface;

use App\Core\Config;
use App\Infrastructure\Mail\MailerInterface;
use App\Infrastructure\Mail\Template\OrderMailTemplate;
use App\Infrastructure\Mail\Template\PasswordResetMailDto;
use App\Infrastructure\Mail\Template\PasswordResetMailTemplate;
use App\Repository\Contract\OrderNotificationRepositoryInterface;
use Throwable;

/**
 * Servicio instanciable de notificaciones por correo usando transporte desacoplado y plantillas DTO.
 */
class MailerService implements NotificationServiceInterface, OrderNotifierInterface
{
    public function __construct(
        private OrderNotificationRepositoryInterface $orderNotifications,
        private MailerInterface $transport,
        private Config $config,
        private OrderMailTemplate $orderTemplate,
        private PasswordResetMailTemplate $resetTemplate
    ) {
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
            $dto = $this->orderNotifications->findOrderMailDto($idPedido, $this->config->mailFromName);
            if ($dto === null) {
                return false;
            }

            $message = $this->orderTemplate->render($dto);
            if ($message === null) {
                return false;
            }

            return $this->transport->send($message);
        } catch (Throwable $e) {
            error_log('[notificarPedido] pedido ' . $idPedido . ': ' . $e->getMessage());
            return false;
        }
    }
}

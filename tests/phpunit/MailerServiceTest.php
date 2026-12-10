<?php

declare(strict_types=1);

namespace Tests;

use App\Core\Config;
use App\Infrastructure\Mail\ArrayMailer;
use App\Infrastructure\Mail\Template\OrderMailDto;
use App\Infrastructure\Mail\Template\OrderMailTemplate;
use App\Infrastructure\Mail\Template\PasswordResetMailTemplate;
use App\Repository\Contract\OrderNotificationRepositoryInterface;
use App\Services\MailerService;
use PHPUnit\Framework\TestCase;

final class MailerServiceTest extends TestCase
{
    public function testNotifyOrderAndPasswordResetUseFakeTransportAndRepository(): void
    {
        $repo = new class () implements OrderNotificationRepositoryInterface {
            public function findOrderMailDto(int $orderId, string $defaultStoreName): ?OrderMailDto
            {
                if ($orderId !== 42) {
                    return null;
                }

                return new OrderMailDto(
                    orderId: 42,
                    status: 'PAGADO',
                    customerName: 'Ana',
                    customerEmail: 'ana@test.com',
                    paymentMethod: 'DINERO_DIGITAL',
                    shippingAddress: 'Cra 5 # 10-20, Centro, Neiva, Colombia',
                    storeName: $defaultStoreName,
                    items: [['nombre' => 'Mouse Pro', 'cantidad' => 1, 'precio' => 120000.0]]
                );
            }
        };

        $transport = new ArrayMailer();
        $config = new Config(
            dbHost: '127.0.0.1',
            dbPort: 3306,
            dbName: 'test',
            dbUser: 'root',
            dbPass: '',
            mailEnabled: true,
            mailHost: 'smtp.test',
            mailPort: 587,
            mailEncryption: 'tls',
            mailUser: 'user@test.com',
            mailPass: 'secret',
            mailFrom: 'user@test.com',
            mailFromName: 'TechnoStore',
            appUrl: 'http://localhost/TechnoStore'
        );

        $service = new MailerService(
            $repo,
            $transport,
            $config,
            new OrderMailTemplate(),
            new PasswordResetMailTemplate()
        );

        self::assertTrue($service->notifyOrder(42));
        self::assertFalse($service->notifyOrder(999));
        self::assertTrue($service->sendPasswordReset('ana@test.com', 'Ana', 'http://localhost/TechnoStore/frontend/reset-password.php?token=abc'));
        self::assertCount(2, $transport->sent());
    }
}

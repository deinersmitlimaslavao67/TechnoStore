<?php

declare(strict_types=1);

namespace Tests;

use App\Domain\Enum\OrderStatus;
use App\Domain\Enum\PaymentMethod;
use App\Domain\Enum\Role;
use App\Domain\Enum\TransactionType;
use PHPUnit\Framework\TestCase;

final class OrderStatusTest extends TestCase
{
    public function testAllowedTransitionsFollowBusinessLifecycle(): void
    {
        self::assertTrue(OrderStatus::Pendiente->canTransitionTo(OrderStatus::Pagado));
        self::assertTrue(OrderStatus::Pendiente->canTransitionTo(OrderStatus::Cancelado));
        self::assertFalse(OrderStatus::Pendiente->canTransitionTo(OrderStatus::Enviado));
        self::assertFalse(OrderStatus::Pendiente->canTransitionTo(OrderStatus::Entregado));

        self::assertTrue(OrderStatus::Pagado->canTransitionTo(OrderStatus::Enviado));
        self::assertTrue(OrderStatus::Pagado->canTransitionTo(OrderStatus::Cancelado));
        self::assertFalse(OrderStatus::Pagado->canTransitionTo(OrderStatus::Entregado));

        self::assertTrue(OrderStatus::Enviado->canTransitionTo(OrderStatus::Entregado));
        self::assertTrue(OrderStatus::Enviado->canTransitionTo(OrderStatus::Cancelado));
        self::assertFalse(OrderStatus::Enviado->canTransitionTo(OrderStatus::Pendiente));
    }

    public function testTerminalStatusesAllowNoFurtherTransitions(): void
    {
        self::assertSame([], OrderStatus::Carrito->allowedTransitions());
        self::assertSame([], OrderStatus::Entregado->allowedTransitions());
        self::assertSame([], OrderStatus::Cancelado->allowedTransitions());
        self::assertFalse(OrderStatus::Entregado->canTransitionTo(OrderStatus::Cancelado));
        self::assertFalse(OrderStatus::Cancelado->canTransitionTo(OrderStatus::Pendiente));
    }

    public function testPurchasedCasesExcludeCartAndCancelled(): void
    {
        $purchased = OrderStatus::purchasedCases();
        self::assertContains(OrderStatus::Pendiente, $purchased);
        self::assertContains(OrderStatus::Pagado, $purchased);
        self::assertContains(OrderStatus::Enviado, $purchased);
        self::assertContains(OrderStatus::Entregado, $purchased);
        self::assertNotContains(OrderStatus::Carrito, $purchased);
        self::assertNotContains(OrderStatus::Cancelado, $purchased);
    }

    public function testRoleAndDomainEnumsHaveExpectedBackedValues(): void
    {
        self::assertSame('CLIENTE', Role::Cliente->value);
        self::assertSame('ADMINISTRADOR', Role::Administrador->value);
        self::assertSame('Dinero digital', PaymentMethod::DineroDigital->value);
        self::assertTrue(TransactionType::Pago->isDebit());
        self::assertFalse(TransactionType::Recarga->isDebit());
        self::assertFalse(TransactionType::Reembolso->isDebit());
    }
}

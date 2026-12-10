<?php

declare(strict_types=1);

namespace Tests;

use App\Domain\Entity\Wallet;
use App\Domain\Exception\InsufficientFundsException;
use App\Domain\ValueObject\Address;
use App\Domain\ValueObject\Email;
use App\Domain\ValueObject\Money;
use App\Http\Request\ImageUrlValidator;
use App\Services\ReceiptNumberGenerator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class DomainValueObjectsTest extends TestCase
{
    public function testEmailNormalizesAndRejectsInvalidFormat(): void
    {
        $email = new Email('  Cliente@TechnoStore.CO  ');
        self::assertSame('Cliente@TechnoStore.CO', $email->value);
        self::assertTrue($email->equals(Email::fromString('cliente@technostore.co')));

        $this->expectException(InvalidArgumentException::class);
        new Email('correo-invalido');
    }

    public function testMoneyHandlesArithmeticAndRejectsNegative(): void
    {
        $a = Money::fromFloat(15000.50);
        $b = Money::fromFloat(4999.50);
        self::assertSame(20000.0, $a->add($b)->amount);
        self::assertSame(10001.0, $a->subtract($b)->amount);

        $this->expectException(InvalidArgumentException::class);
        Money::fromFloat(-10.0);
    }

    public function testAddressValidatesShippingFields(): void
    {
        $addr = Address::forShipping('Colombia', 'Neiva', 'Centro', 'Cra 5 # 10-20');
        self::assertSame('Colombia', $addr->country);
        self::assertSame('Neiva', $addr->city);

        $this->expectException(InvalidArgumentException::class);
        Address::forShipping('', 'Neiva', 'Centro', 'Cra 5 # 10-20');
    }

    public function testWalletCreditDebitAndInsufficientFunds(): void
    {
        $wallet = new Wallet(1, 50000.0);
        self::assertSame(75000.0, $wallet->credit(25000.0));
        self::assertSame(45000.0, $wallet->debit(30000.0));

        $this->expectException(InsufficientFundsException::class);
        $wallet->debit(100000.0);
    }

    public function testImageUrlValidatorAndReceiptGenerator(): void
    {
        self::assertTrue(ImageUrlValidator::isSafeImageUrl('img/laptop.png'));
        self::assertTrue(ImageUrlValidator::isSafeImageUrl('https://cdn.example.com/p/1.webp'));
        self::assertFalse(ImageUrlValidator::isSafeImageUrl('javascript:alert(1)'));
        self::assertFalse(ImageUrlValidator::isSafeImageUrl('/etc/passwd'));

        $gen = new ReceiptNumberGenerator();
        self::assertSame('COMP-000001', $gen->generate(1));
        self::assertSame('COMP-000123', $gen->generate(123));
    }
}

<?php

declare(strict_types=1);

namespace Tests;

use App\Core\ExceptionHandler;
use App\Domain\Exception\ConflictException;
use App\Domain\Exception\DomainException;
use App\Domain\Exception\ForbiddenException;
use App\Domain\Exception\InsufficientFundsException;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use InvalidArgumentException;
use PDOException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ExceptionHandlerTest extends TestCase
{
    public function testDomainExceptionsExposeSafeBusinessMessageAndStatus(): void
    {
        $handler = new ExceptionHandler();

        self::assertSame(['status' => 400, 'message' => 'Dato inválido'], $handler->format(new ValidationException('Dato inválido')));
        self::assertSame(['status' => 403, 'message' => 'Sin permiso'], $handler->format(new ForbiddenException('Sin permiso')));
        self::assertSame(['status' => 404, 'message' => 'No existe'], $handler->format(new NotFoundException('No existe')));
        self::assertSame(['status' => 409, 'message' => 'Duplicado'], $handler->format(new ConflictException('Duplicado')));
        self::assertSame(['status' => 400, 'message' => 'Saldo insuficiente'], $handler->format(new InsufficientFundsException('Saldo insuficiente')));
        self::assertSame(['status' => 429, 'message' => 'Demasiados intentos'], $handler->format(new DomainException('Demasiados intentos', 429)));
    }

    public function testInternalExceptionsNeverLeakInternalDetails(): void
    {
        $handler = new ExceptionHandler();

        $runtime = $handler->format(new RuntimeException('SQLSTATE secret path /var/www/secret'));
        self::assertSame(500, $runtime['status']);
        self::assertSame('Error interno del servidor', $runtime['message']);
        self::assertStringNotContainsString('secret', $runtime['message']);

        $invalid = $handler->format(new InvalidArgumentException('Internal debug detail'));
        self::assertSame(400, $invalid['status']);
        self::assertSame('Solicitud inválida', $invalid['message']);

        $pdo = new PDOException('SQLSTATE[42S22]: Column not found');
        $pdo->errorInfo = ['42S22', 1054, 'Unknown column'];
        $formattedPdo = $handler->format($pdo);
        self::assertSame(500, $formattedPdo['status']);
        self::assertSame('Error de base de datos', $formattedPdo['message']);
    }

    public function testStatusForMapsAllExceptionTypes(): void
    {
        $handler = new ExceptionHandler();

        self::assertSame(404, $handler->statusFor(new NotFoundException('x')));
        self::assertSame(403, $handler->statusFor(new ForbiddenException('x')));
        self::assertSame(409, $handler->statusFor(new ConflictException('x')));
        self::assertSame(400, $handler->statusFor(new InvalidArgumentException('x')));
        self::assertSame(500, $handler->statusFor(new RuntimeException('x')));
        self::assertSame(500, $handler->statusFor(new PDOException('x')));
    }
}

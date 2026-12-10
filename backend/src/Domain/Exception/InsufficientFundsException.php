<?php

declare(strict_types=1);

namespace App\Domain\Exception;

/**
 * Saldo insuficiente en billetera digital (HTTP 400).
 */
class InsufficientFundsException extends DomainException
{
    protected int $httpStatus = 400;
}

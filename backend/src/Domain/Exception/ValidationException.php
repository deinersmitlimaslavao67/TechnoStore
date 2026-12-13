<?php

declare(strict_types=1);

namespace App\Domain\Exception;

/**
 * Error de validación de entrada (HTTP 400 / 422).
 */
class ValidationException extends DomainException
{
    protected int $httpStatus = 400;
}

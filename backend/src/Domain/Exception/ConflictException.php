<?php

declare(strict_types=1);

namespace App\Domain\Exception;

/**
 * Conflicto de estado o duplicidad de registro (HTTP 409).
 */
class ConflictException extends DomainException
{
    protected int $httpStatus = 409;
}

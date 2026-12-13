<?php

declare(strict_types=1);

namespace App\Domain\Exception;

/**
 * Acción no permitida por permisos o rol (HTTP 403).
 */
class ForbiddenException extends DomainException
{
    protected int $httpStatus = 403;
}

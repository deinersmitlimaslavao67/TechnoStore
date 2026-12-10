<?php

declare(strict_types=1);

namespace App\Domain\Exception;

/**
 * Recurso o entidad no encontrada (HTTP 404).
 */
class NotFoundException extends DomainException
{
    protected int $httpStatus = 404;
}

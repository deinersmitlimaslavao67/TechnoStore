<?php

declare(strict_types=1);

namespace App\Domain\Exception;

use RuntimeException;
use Throwable;

/**
 * Excepción base de dominio con estado HTTP asociado.
 */
class DomainException extends RuntimeException
{
    protected int $httpStatus = 400;

    public function __construct(string $message = 'Error de dominio', int $httpStatus = 0, ?Throwable $previous = null)
    {
        if ($httpStatus > 0) {
            $this->httpStatus = $httpStatus;
        }
        parent::__construct($message, 0, $previous);
    }

    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }
}

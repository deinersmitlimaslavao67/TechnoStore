<?php

declare(strict_types=1);

namespace App\Core;

use App\Domain\Exception\ConflictException;
use App\Domain\Exception\DomainException;
use App\Domain\Exception\ForbiddenException;
use App\Domain\Exception\InsufficientFundsException;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use InvalidArgumentException;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * Manejador centralizado de excepciones para todos los endpoints HTTP.
 */
class ExceptionHandler
{
    public function run(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (Throwable $e) {
            $this->handle($e);
            return null;
        }
    }

    public function handle(Throwable $e): void
    {
        if ($e instanceof DomainException) {
            Response::error($e->getMessage(), $e->getHttpStatus());
            return;
        }

        if ($e instanceof InvalidArgumentException || $e instanceof RuntimeException) {
            Response::error($e->getMessage(), 400);
            return;
        }

        if ($e instanceof PDOException) {
            $info = $e->errorInfo ?? [];
            if (($info[0] ?? '') === '45000') {
                Response::error((string) ($info[2] ?? 'Operación no permitida'), 400);
                return;
            }
            if ((int) ($info[1] ?? 0) === 1062) {
                Response::error('Ya existe un registro con ese correo o nombre', 409);
                return;
            }
            if ((int) ($info[1] ?? 0) === 1054) {
                Response::error(
                    'La base de datos aún no está actualizada. Cierra sesión, vuelve a entrar y reintenta.',
                    500
                );
                return;
            }

            error_log('[TechnoStore PDOException] ' . $e->getMessage());
            Response::error('Error de base de datos', 500);
            return;
        }

        error_log('[TechnoStore] ' . $e->getMessage());
        Response::error('Error interno del servidor', 500);
    }

    public function statusFor(Throwable $e): int
    {
        return match (true) {
            $e instanceof NotFoundException          => 404,
            $e instanceof ForbiddenException         => 403,
            $e instanceof ConflictException          => 409,
            $e instanceof ValidationException        => $e->getHttpStatus(),
            $e instanceof InsufficientFundsException => $e->getHttpStatus(),
            $e instanceof DomainException            => $e->getHttpStatus(),
            $e instanceof InvalidArgumentException   => 400,
            $e instanceof RuntimeException           => 400,
            $e instanceof PDOException               => 500,
            default                                  => 500,
        };
    }
}

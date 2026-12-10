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
 * Solo expone el mensaje exacto para excepciones de dominio; errores internos se registran en log.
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

    /**
     * Construye el payload y código HTTP seguro para cualquier excepción (útil para tests y HTTP).
     *
     * @return array{status: int, message: string}
     */
    public function format(Throwable $e): array
    {
        if ($e instanceof DomainException) {
            return ['status' => $e->getHttpStatus(), 'message' => $e->getMessage()];
        }

        if ($e instanceof PDOException) {
            $info = $e->errorInfo ?? [];
            if (($info[0] ?? '') === '45000') {
                return ['status' => 400, 'message' => (string) ($info[2] ?? 'Operación no permitida')];
            }
            if ((int) ($info[1] ?? 0) === 1062) {
                return ['status' => 409, 'message' => 'Ya existe un registro con ese correo o nombre'];
            }

            error_log('[TechnoStore PDOException] ' . $e->getMessage());
            return ['status' => 500, 'message' => 'Error de base de datos'];
        }

        if ($e instanceof InvalidArgumentException) {
            error_log('[TechnoStore InvalidArgumentException] ' . $e->getMessage());
            return ['status' => 400, 'message' => 'Solicitud inválida'];
        }

        if ($e instanceof RuntimeException) {
            error_log('[TechnoStore RuntimeException] ' . $e->getMessage());
            return ['status' => 500, 'message' => 'Error interno del servidor'];
        }

        error_log('[TechnoStore] ' . $e->getMessage());
        return ['status' => 500, 'message' => 'Error interno del servidor'];
    }

    public function handle(Throwable $e): void
    {
        $formatted = $this->format($e);
        Response::error($formatted['message'], $formatted['status']);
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
            $e instanceof RuntimeException           => 500,
            $e instanceof PDOException               => 500,
            default                                  => 500,
        };
    }
}

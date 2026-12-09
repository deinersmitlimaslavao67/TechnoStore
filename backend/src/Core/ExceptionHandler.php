<?php

declare(strict_types=1);

namespace App\Core;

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
        }
    }

    public function handle(Throwable $e): never
    {
        if ($e instanceof InvalidArgumentException || $e instanceof RuntimeException) {
            Response::error($e->getMessage(), $this->normalizeStatus((int) $e->getCode(), 400));
        }

        if ($e instanceof PDOException) {
            $info = $e->errorInfo ?? [];
            if (($info[0] ?? '') === '45000') {
                Response::error((string) ($info[2] ?? 'Operación no permitida'), 400);
            }
            if ((int) ($info[1] ?? 0) === 1062) {
                Response::error('Ya existe un registro con ese correo o nombre', 400);
            }
            if ((int) ($info[1] ?? 0) === 1054) {
                Response::error(
                    'La base de datos aún no está actualizada. Cierra sesión, vuelve a entrar y reintenta.',
                    500
                );
            }

            error_log('[TechnoStore PDOException] ' . $e->getMessage());
            Response::error('Error de base de datos', 500);
        }

        error_log('[TechnoStore] ' . $e->getMessage());
        Response::error('Error interno del servidor', 500);
    }

    private function normalizeStatus(int $code, int $fallback): int
    {
        return ($code >= 400 && $code <= 599) ? $code : $fallback;
    }
}

<?php

declare(strict_types=1);

namespace App\Services;

use App\Domain\Enum\Role;
use App\Domain\Exception\DomainException;
use App\Domain\Exception\ForbiddenException;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Repository\Pdo\FeedbackRepository;

/**
 * Servicio de lógica de negocio para reportes de errores y sugerencias (feedback).
 */
class FeedbackService
{
    private const ALLOWED_TYPES = ['ERROR', 'SUGERENCIA'];
    private const ALLOWED_ORIGINS = ['USUARIO', 'JAVASCRIPT'];
    private const ALLOWED_STATUSES = ['NUEVO', 'EN_REVISION', 'RESUELTO'];
    private const RATE_LIMIT_MAX = 20;

    public function __construct(private FeedbackRepository $repository)
    {
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listAll(array $user): array
    {
        if (($user['rol'] ?? '') !== Role::Administrador->value) {
            throw new ForbiddenException('Solo para administradores.');
        }

        return $this->repository->listLatest();
    }

    public function submit(array $user, array $input): int
    {
        $type   = (string) ($input['tipo'] ?? '');
        $origin = (string) ($input['origen'] ?? 'USUARIO');
        $detail = trim((string) ($input['detalle'] ?? ''));
        $stack  = trim((string) ($input['stack_trace'] ?? ''));
        $page   = trim((string) ($input['pagina'] ?? ''));

        if (!in_array($type, self::ALLOWED_TYPES, true)) {
            throw new ValidationException('Selecciona un tipo de reporte válido.', 422);
        }
        if (!in_array($origin, self::ALLOWED_ORIGINS, true)) {
            $origin = 'USUARIO';
        }
        if ($detail === '' || mb_strlen($detail, 'UTF-8') > 2000) {
            throw new ValidationException('El reporte debe tener entre 1 y 2000 caracteres.', 422);
        }

        $userId = (int) ($user['id_usuario'] ?? 0);
        if ($this->repository->countRecentByUser($userId) >= self::RATE_LIMIT_MAX) {
            throw new DomainException('Alcanzaste el límite temporal de reportes. Inténtalo más tarde.', 429);
        }

        $safeStack = ($origin === 'JAVASCRIPT' && $stack !== '')
            ? mb_substr($stack, 0, 6000, 'UTF-8')
            : null;

        return $this->repository->create(
            $userId,
            $type,
            $origin,
            $detail,
            $safeStack,
            mb_substr($page, 0, 500, 'UTF-8')
        );
    }

    public function updateStatus(array $user, array $input): void
    {
        if (($user['rol'] ?? '') !== Role::Administrador->value) {
            throw new ForbiddenException('Solo para administradores.');
        }

        $id     = filter_var($input['id_reporte'] ?? null, FILTER_VALIDATE_INT);
        $status = (string) ($input['estado'] ?? '');
        if (!$id || !in_array($status, self::ALLOWED_STATUSES, true)) {
            throw new ValidationException('Identificador o estado no válido.', 422);
        }

        if (!$this->repository->existsById((int) $id)) {
            throw new NotFoundException('Reporte no encontrado.');
        }

        $this->repository->updateStatus((int) $id, $status);
    }
}

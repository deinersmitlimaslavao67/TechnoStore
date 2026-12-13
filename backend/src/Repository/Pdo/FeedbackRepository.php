<?php

declare(strict_types=1);

namespace App\Repository\Pdo;

/**
 * Repositorio PDO de reportes de errores y sugerencias (feedback).
 */
class FeedbackRepository extends BaseRepository
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function listLatest(int $limit = 200): array
    {
        return $this->fetchAll(
            'SELECT r.id_reporte, r.tipo, r.origen, r.detalle, r.stack_trace, r.pagina, r.estado,
                    r.fecha_creacion, u.nombre, u.apellido, u.correo
               FROM feedback_reportes r
               JOIN usuario u ON u.id_usuario = r.id_usuario
              ORDER BY r.fecha_creacion DESC, r.id_reporte DESC
              LIMIT ' . max(1, $limit)
        );
    }

    public function countRecentByUser(int $userId, int $minutes = 10): int
    {
        $row = $this->fetchOne(
            'SELECT COUNT(*) AS total
               FROM feedback_reportes
              WHERE id_usuario = ? AND fecha_creacion >= DATE_SUB(NOW(), INTERVAL ? MINUTE)',
            [$userId, max(1, $minutes)]
        );

        return (int) ($row['total'] ?? 0);
    }

    public function create(
        int $userId,
        string $type,
        string $origin,
        string $detail,
        ?string $stackTrace,
        string $page
    ): int {
        $this->execute(
            'INSERT INTO feedback_reportes (id_usuario, tipo, origen, detalle, stack_trace, pagina)
             VALUES (?, ?, ?, ?, ?, ?)',
            [$userId, $type, $origin, $detail, $stackTrace, $page]
        );

        return $this->lastInsertId();
    }

    public function existsById(int $id): bool
    {
        return $this->fetchOne(
            'SELECT 1 FROM feedback_reportes WHERE id_reporte = ?',
            [$id]
        ) !== null;
    }

    public function updateStatus(int $id, string $status): void
    {
        $this->execute(
            'UPDATE feedback_reportes SET estado = ? WHERE id_reporte = ?',
            [$status, $id]
        );
    }
}

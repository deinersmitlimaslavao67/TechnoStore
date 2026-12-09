<?php

namespace App\Controllers;

use App\Core\Response;
use App\Domain\Enum\Role;
use App\Services\AuthService;
use App\Services\ReportService;
use InvalidArgumentException;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * Controlador de descarga de reportes administrativos en Excel (.xlsx).
 */
class ReportController
{
    public function __construct(private ReportService $reports)
    {
    }

    public function download(array $params = []): void
    {
        $user = AuthService::currentUser();
        if (!$user) {
            Response::error('Debes iniciar sesión para descargar reportes', 401);
        }
        if (($user['rol'] ?? '') !== Role::Administrador->value) {
            Response::error('Solo para administradores', 403);
        }

        $type = trim((string) ($params['tipo'] ?? ''));

        try {
            $report = $this->reports->buildReport($type);
            $report['exporter']->send($report['filename']);
        } catch (InvalidArgumentException | RuntimeException $e) {
            Response::error($e->getMessage(), (int) $e->getCode() ?: 400);
        } catch (PDOException $e) {
            error_log('[reporte.php] ' . $e->getMessage());
            // 1054 = columna desconocida: detalle_pedido.precio_unitario la crea api.php al iniciar sesión
            $message = (($e->errorInfo[1] ?? 0) == 1054)
                ? 'La base de datos aún no está actualizada. Cierra sesión, vuelve a entrar y reintenta.'
                : 'Error de base de datos al generar el reporte';
            Response::error($message, 500);
        } catch (Throwable $e) {
            error_log('[reporte.php] ' . $e->getMessage());
            Response::error('Error interno al generar el reporte', 500);
        }
    }
}

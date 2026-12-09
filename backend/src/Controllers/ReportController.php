<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Response;
use App\Domain\Enum\Role;
use App\Services\AuthService;
use App\Services\ReportService;

/**
 * Controlador de descarga de reportes administrativos en Excel (.xlsx).
 */
class ReportController
{
    public function __construct(
        private ReportService $reports,
        private AuthService $auth
    ) {
    }

    public function download(array $params = []): void
    {
        $user = $this->auth->currentUser();
        if (!$user) {
            Response::error('Debes iniciar sesión para descargar reportes', 401);
        }
        if (($user['rol'] ?? '') !== Role::Administrador->value) {
            Response::error('Solo para administradores', 403);
        }

        $type = trim((string) ($params['tipo'] ?? ''));
        $report = $this->reports->buildReport($type);
        $safeName = preg_replace('/[^A-Za-z0-9_.-]/', '_', $report['filename']);

        if (!headers_sent()) {
            header('Content-Type: ' . $report['contentType']);
            header('Content-Disposition: attachment; filename="' . $safeName . '"');
            header('Content-Length: ' . strlen($report['binary']));
            header('Cache-Control: no-store, no-cache, must-revalidate');
            header('X-Content-Type-Options: nosniff');
        }

        echo $report['binary'];
    }
}

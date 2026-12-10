<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Domain\Enum\Role;
use App\Domain\Exception\DomainException;
use App\Domain\Exception\ForbiddenException;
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

    public function download(Request $request): void
    {
        $user = $this->auth->currentUser();
        if (!$user) {
            throw new DomainException('Debes iniciar sesión para descargar reportes', 401);
        }
        if (($user['rol'] ?? '') !== Role::Administrador->value) {
            throw new ForbiddenException('Solo para administradores');
        }

        $type = $request->input('tipo');
        $report = $this->reports->buildReport($type);
        $safeName = preg_replace('/[^A-Za-z0-9_.-]/', '_', $report['filename']);

        Response::binary($report['binary'], [
            'Content-Type'           => $report['contentType'],
            'Content-Disposition'    => 'attachment; filename="' . $safeName . '"',
            'Content-Length'         => (string) strlen($report['binary']),
            'Cache-Control'          => 'no-store, no-cache, must-revalidate',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}

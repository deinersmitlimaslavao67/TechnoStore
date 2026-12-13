<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Domain\Exception\DomainException;
use App\Domain\Exception\ValidationException;
use App\Services\AuthService;
use App\Services\FeedbackService;

/**
 * Controlador de reportes de errores y sugerencias (feedback).
 */
class FeedbackController
{
    public function __construct(
        private FeedbackService $feedback,
        private AuthService $auth
    ) {
    }

    public function list(Request $request): void
    {
        $user = $this->requireAuthenticatedUser();
        Response::json(['data' => $this->feedback->listAll($user)]);
    }

    public function submit(Request $request): void
    {
        $input = $request->json();
        if (empty($input)) {
            throw new ValidationException('Solicitud no válida.');
        }

        $user = $this->requireAuthenticatedUser();
        $id = $this->feedback->submit($user, $input);
        Response::json(['id_reporte' => $id], 201);
    }

    public function updateStatus(Request $request): void
    {
        $input = $request->json();
        if (empty($input)) {
            throw new ValidationException('Solicitud no válida.');
        }

        $user = $this->requireAuthenticatedUser();
        $this->feedback->updateStatus($user, $input);
        Response::json();
    }

    /**
     * @return array<string, mixed>
     */
    private function requireAuthenticatedUser(): array
    {
        $user = $this->auth->currentUser();
        if (!is_array($user) || empty($user['id_usuario'])) {
            throw new DomainException('Debes iniciar sesión para usar los reportes.', 401);
        }

        return $user;
    }
}

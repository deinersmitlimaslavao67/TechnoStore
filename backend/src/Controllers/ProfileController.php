<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Response;
use App\Services\AuthService;
use App\Services\ProfileRequest;
use App\Services\ProfileService;

/**
 * Controlador del perfil propio del usuario autenticado.
 */
class ProfileController
{
    public function __construct(
        private AuthService $auth,
        private ProfileService $profiles
    ) {
    }

    private function param(array $params, string $key, string $default = ''): string
    {
        return isset($params[$key]) ? trim((string) $params[$key]) : $default;
    }

    public function obtener(array $params = []): void
    {
        $u = $this->auth->needAuth();
        Response::json(['data' => $this->profiles->getProfile((int) $u['id_usuario'])]);
    }

    public function actualizar(array $params = []): void
    {
        $u = $this->auth->needAuth();
        $updatedUser = $this->profiles->updateProfile(
            (int) $u['id_usuario'],
            ProfileRequest::fromArray($params)
        );
        Response::json(['user' => $updatedUser]);
    }

    public function cambiarPassword(array $params = []): void
    {
        $u = $this->auth->needAuth();
        $this->profiles->changePassword(
            (int) $u['id_usuario'],
            $this->param($params, 'password_actual'),
            $this->param($params, 'password_nueva')
        );
        Response::json(['message' => 'Contraseña actualizada']);
    }
}

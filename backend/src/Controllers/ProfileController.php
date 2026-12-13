<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Services\AuthService;
use App\Http\Request\ProfileRequest;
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

    public function obtener(Request $request): void
    {
        $u = $this->auth->needAuth();
        Response::json(['data' => $this->profiles->getProfile((int) $u['id_usuario'])]);
    }

    public function actualizar(Request $request): void
    {
        $u = $this->auth->needAuth();
        $updatedUser = $this->profiles->updateProfile(
            (int) $u['id_usuario'],
            ProfileRequest::fromArray($request->all())
        );
        Response::json(['user' => $updatedUser]);
    }

    public function cambiarPassword(Request $request): void
    {
        $u = $this->auth->needAuth();
        $this->profiles->changePassword(
            (int) $u['id_usuario'],
            $request->input('password_actual'),
            $request->input('password_nueva')
        );
        Response::json(['message' => 'Contraseña actualizada']);
    }
}

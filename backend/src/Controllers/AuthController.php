<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Middleware\CsrfMiddleware;
use App\Core\Request;
use App\Core\Response;
use App\Services\AuthService;
use App\Services\PasswordResetService;

/**
 * Controlador de autenticación, sesión y recuperación única de contraseña.
 */
class AuthController
{
    public function __construct(
        private AuthService $auth,
        private PasswordResetService $passwordResets,
        private CsrfMiddleware $csrf
    ) {
    }

    public function sesion(Request $request): void
    {
        Response::json([
            'user'       => $this->auth->currentUser(),
            'csrf_token' => $this->csrf->token(),
        ]);
    }

    public function logout(Request $request): void
    {
        $this->auth->logout();
        Response::json();
    }

    public function login(Request $request): void
    {
        $user = $this->auth->login(
            $request->input('correo'),
            $request->input('password')
        );
        Response::json(['user' => $user]);
    }

    public function registrar(Request $request): void
    {
        $user = $this->auth->register([
            'nombre'    => $request->input('nombre'),
            'apellido'  => $request->input('apellido'),
            'correo'    => $request->input('correo'),
            'telefono'  => $request->input('telefono'),
            'direccion' => $request->input('direccion'),
            'pais'      => $request->input('pais'),
            'ciudad'    => $request->input('ciudad'),
            'barrio'    => $request->input('barrio'),
            'password'  => $request->input('password'),
            'terminos'  => $request->input('terminos'),
        ]);
        Response::json(['user' => $user]);
    }

    public function forgotPassword(Request $request): void
    {
        $this->passwordResets->requestReset($request->input('correo'));
        Response::json(['message' => 'Si el correo está registrado, recibirás un enlace para restablecer tu contraseña.']);
    }

    public function resetPassword(Request $request): void
    {
        $this->passwordResets->resetPassword(
            $request->input('token'),
            $request->input('password'),
            $request->input('password_confirmacion')
        );
        Response::json(['message' => 'Tu contraseña fue actualizada. Ya puedes iniciar sesión.']);
    }
}

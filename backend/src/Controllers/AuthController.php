<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Response;
use App\Services\AuthService;

/**
 * Controlador de autenticación, sesión y recuperación de contraseña.
 */
class AuthController
{
    public function __construct(private AuthService $auth)
    {
    }

    private function param(array $params, string $key, string $default = ''): string
    {
        return isset($params[$key]) ? trim((string) $params[$key]) : $default;
    }

    public function sesion(): void
    {
        Response::json(['user' => $this->auth->currentUser()]);
    }

    public function logout(): void
    {
        $this->auth->logout();
        Response::json();
    }

    public function login(array $params = []): void
    {
        $user = $this->auth->login(
            $this->param($params, 'correo'),
            $this->param($params, 'password')
        );
        Response::json(['user' => $user]);
    }

    public function registrar(array $params = []): void
    {
        $user = $this->auth->register([
            'nombre'    => $this->param($params, 'nombre'),
            'apellido'  => $this->param($params, 'apellido'),
            'correo'    => $this->param($params, 'correo'),
            'telefono'  => $this->param($params, 'telefono'),
            'direccion' => $this->param($params, 'direccion'),
            'pais'      => $this->param($params, 'pais'),
            'ciudad'    => $this->param($params, 'ciudad'),
            'barrio'    => $this->param($params, 'barrio'),
            'password'  => $this->param($params, 'password'),
            'terminos'  => $this->param($params, 'terminos'),
        ]);
        Response::json(['user' => $user]);
    }

    public function forgotPassword(array $params = []): void
    {
        $this->auth->forgotPassword($this->param($params, 'correo'));
        Response::json(['message' => 'Si el correo está registrado, recibirás un enlace para restablecer tu contraseña.']);
    }

    public function resetPassword(array $params = []): void
    {
        $this->auth->resetPassword(
            $this->param($params, 'token'),
            $this->param($params, 'password'),
            $this->param($params, 'password_confirmacion')
        );
        Response::json(['message' => 'Tu contraseña fue actualizada. Ya puedes iniciar sesión.']);
    }

    public function solicitarRecuperacion(array $params = []): void
    {
        $this->auth->requestRecovery($this->param($params, 'correo'));
        Response::json(['message' => 'Si el correo está registrado y el servicio de correo está disponible, recibirás instrucciones para restablecer tu contraseña.']);
    }

    public function restablecerPassword(array $params = []): void
    {
        $this->auth->completeRecovery(
            $this->param($params, 'token'),
            $this->param($params, 'password')
        );
        Response::json(['message' => 'Tu contraseña fue restablecida. Ya puedes iniciar sesión.']);
    }
}

<?php

namespace App\Controllers;

use App\Core\Response;
use App\Services\AuthService;

/**
 * Controlador de autenticación, sesión y recuperación de contraseña.
 */
class AuthController
{
    private static function param(array $params, string $key, string $default = ''): string
    {
        return isset($params[$key]) ? trim((string) $params[$key]) : $default;
    }

    public static function sesion(array $params = []): void
    {
        Response::json(['user' => AuthService::currentUser()]);
    }

    public static function logout(array $params = []): void
    {
        AuthService::logout();
        Response::json();
    }

    public static function login(array $params = []): void
    {
        $user = AuthService::login(
            self::param($params, 'correo'),
            self::param($params, 'password')
        );
        Response::json(['user' => $user]);
    }

    public static function registrar(array $params = []): void
    {
        $user = AuthService::register([
            'nombre'    => self::param($params, 'nombre'),
            'apellido'  => self::param($params, 'apellido'),
            'correo'    => self::param($params, 'correo'),
            'telefono'  => self::param($params, 'telefono'),
            'direccion' => self::param($params, 'direccion'),
            'pais'      => self::param($params, 'pais'),
            'ciudad'    => self::param($params, 'ciudad'),
            'barrio'    => self::param($params, 'barrio'),
            'password'  => self::param($params, 'password'),
            'terminos'  => self::param($params, 'terminos'),
        ]);
        Response::json(['user' => $user]);
    }

    public static function forgotPassword(array $params = []): void
    {
        AuthService::forgotPassword(self::param($params, 'correo'));
        Response::json(['message' => 'Si el correo está registrado, recibirás un enlace para restablecer tu contraseña.']);
    }

    public static function resetPassword(array $params = []): void
    {
        AuthService::resetPassword(
            self::param($params, 'token'),
            self::param($params, 'password'),
            self::param($params, 'password_confirmacion')
        );
        Response::json(['message' => 'Tu contraseña fue actualizada. Ya puedes iniciar sesión.']);
    }

    public static function solicitarRecuperacion(array $params = []): void
    {
        AuthService::requestRecovery(self::param($params, 'correo'));
        Response::json(['message' => 'Si el correo está registrado y el servicio de correo está disponible, recibirás instrucciones para restablecer tu contraseña.']);
    }

    public static function restablecerPassword(array $params = []): void
    {
        AuthService::completeRecovery(
            self::param($params, 'token'),
            self::param($params, 'password')
        );
        Response::json(['message' => 'Tu contraseña fue restablecida. Ya puedes iniciar sesión.']);
    }
}

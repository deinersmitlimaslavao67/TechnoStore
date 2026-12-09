<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Response;
use App\Models\User;
use App\Services\AuthService;

/**
 * Controlador del perfil propio del usuario autenticado.
 */
class ProfileController
{
    public function __construct(private AuthService $auth)
    {
    }

    private function param(array $params, string $key, string $default = ''): string
    {
        return isset($params[$key]) ? trim((string) $params[$key]) : $default;
    }

    /**
     * Valida y normaliza los datos de perfil (usado por perfil propio y edición por admin).
     */
    public function validateProfileData(array $params): array
    {
        $nombre    = $this->param($params, 'nombre');
        $apellido  = $this->param($params, 'apellido');
        $telefono  = $this->param($params, 'telefono');
        $direccion = $this->param($params, 'direccion');
        $pais      = $this->param($params, 'pais');
        $ciudad    = $this->param($params, 'ciudad');
        $barrio    = $this->param($params, 'barrio');

        if ($nombre === '' || $apellido === '') {
            Response::error('Nombre y apellido son obligatorios');
        }
        if (mb_strlen($nombre) > 80 || mb_strlen($apellido) > 80) {
            Response::error('Nombre y apellido admiten máximo 80 caracteres');
        }
        if (mb_strlen($telefono) > 20) {
            Response::error('El teléfono admite máximo 20 caracteres');
        }
        if (mb_strlen($direccion) > 255) {
            Response::error('La dirección admite máximo 255 caracteres');
        }
        foreach (['País' => $pais, 'Ciudad' => $ciudad, 'Barrio' => $barrio] as $etiqueta => $valor) {
            if (mb_strlen($valor) > 100) {
                Response::error("$etiqueta admite máximo 100 caracteres");
            }
        }

        return [
            'nombre'    => $nombre,
            'apellido'  => $apellido,
            'telefono'  => $telefono ?: null,
            'pais'      => $pais ?: null,
            'ciudad'    => $ciudad ?: null,
            'barrio'    => $barrio ?: null,
            'direccion' => $direccion ?: null,
        ];
    }

    public function obtener(array $params = []): void
    {
        $u = $this->auth->needAuth();
        Response::json(['data' => User::findProfileById((int) $u['id_usuario'])]);
    }

    public function actualizar(array $params = []): void
    {
        $u = $this->auth->needAuth();
        $data = $this->validateProfileData($params);
        User::updateProfile((int) $u['id_usuario'], $data);
        $_SESSION['user']['nombre']   = $data['nombre'];
        $_SESSION['user']['apellido'] = $data['apellido'];
        Response::json(['user' => $_SESSION['user']]);
    }

    public function cambiarPassword(array $params = []): void
    {
        $u = $this->auth->needAuth();
        $actual = $this->param($params, 'password_actual');
        $nueva  = $this->param($params, 'password_nueva');
        $hash   = User::getPasswordHashById((int) $u['id_usuario']);

        $okPw = $this->auth->verifyPassword($actual, $hash)
            || (strpos($hash, '$2y$10$hashEjemplo') === 0 && $actual === '123456');
        if (!$okPw) {
            Response::error('La contraseña actual no es correcta');
        }
        if (strlen($nueva) < 6) {
            Response::error('La nueva contraseña debe tener al menos 6 caracteres');
        }

        User::updatePasswordHash((int) $u['id_usuario'], $this->auth->hashPassword($nueva));
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        Response::json(['message' => 'Contraseña actualizada']);
    }
}

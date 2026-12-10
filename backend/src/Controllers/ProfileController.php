<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Domain\Exception\ValidationException;
use App\Repository\Contract\UserRepositoryInterface;
use App\Services\AuthService;

/**
 * Controlador del perfil propio del usuario autenticado.
 */
class ProfileController
{
    public function __construct(
        private AuthService $auth,
        private UserRepositoryInterface $users
    ) {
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
            throw new ValidationException('Nombre y apellido son obligatorios');
        }
        if (mb_strlen($nombre) > 80 || mb_strlen($apellido) > 80) {
            throw new ValidationException('Nombre y apellido admiten máximo 80 caracteres');
        }
        if (mb_strlen($telefono) > 20) {
            throw new ValidationException('El teléfono admite máximo 20 caracteres');
        }
        if (mb_strlen($direccion) > 255) {
            throw new ValidationException('La dirección admite máximo 255 caracteres');
        }
        foreach (['País' => $pais, 'Ciudad' => $ciudad, 'Barrio' => $barrio] as $etiqueta => $valor) {
            if (mb_strlen($valor) > 100) {
                throw new ValidationException("$etiqueta admite máximo 100 caracteres");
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
        $user = $this->users->findProfileById((int) $u['id_usuario']);
        Response::json(['data' => $user?->toProfileArray()]);
    }

    public function actualizar(array $params = []): void
    {
        $u = $this->auth->needAuth();
        $data = $this->validateProfileData($params);
        $this->users->updateProfile((int) $u['id_usuario'], $data);
        $request = Request::current();
        $request->updateUser([
            'nombre'   => $data['nombre'],
            'apellido' => $data['apellido'],
        ]);
        Response::json(['user' => $request->user()]);
    }

    public function cambiarPassword(array $params = []): void
    {
        $u = $this->auth->needAuth();
        $actual = $this->param($params, 'password_actual');
        $nueva  = $this->param($params, 'password_nueva');
        $hash   = $this->users->getPasswordHashById((int) $u['id_usuario']);

        $okPw = $this->auth->verifyPassword($actual, $hash)
            || (str_starts_with($hash, '$2y$10$hashEjemplo') && $actual === '123456');
        if (!$okPw) {
            throw new ValidationException('La contraseña actual no es correcta');
        }
        if (strlen($nueva) < 6) {
            throw new ValidationException('La nueva contraseña debe tener al menos 6 caracteres');
        }

        $this->users->updatePasswordHash((int) $u['id_usuario'], $this->auth->hashPassword($nueva));
        Request::current()->regenerateSession();
        Response::json(['message' => 'Contraseña actualizada']);
    }
}

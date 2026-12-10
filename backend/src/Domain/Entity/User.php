<?php

declare(strict_types=1);

namespace App\Domain\Entity;

use App\Domain\Enum\Role;

/**
 * Entidad de dominio tipada para Usuario (sin acceso a base de datos ni métodos estáticos).
 */
class User
{
    public ?int $id;
    public string $nombre;
    public string $apellido;
    public string $correo;
    public Role $rol;
    public ?string $telefono;
    public ?string $pais;
    public ?string $ciudad;
    public ?string $barrio;
    public ?string $direccion;
    public ?string $contrasenaHash;
    public bool $activo;

    public function __construct(
        string $nombre,
        string $apellido,
        string $correo,
        Role|string $rol = Role::Cliente,
        ?int $id = null,
        ?string $telefono = null,
        ?string $pais = null,
        ?string $ciudad = null,
        ?string $barrio = null,
        ?string $direccion = null,
        ?string $contrasenaHash = null,
        bool $activo = true
    ) {
        $this->id             = $id;
        $this->nombre         = $nombre;
        $this->apellido       = $apellido;
        $this->correo         = $correo;
        $this->rol            = $rol instanceof Role ? $rol : (Role::tryFrom($rol) ?? Role::Cliente);
        $this->telefono       = $telefono;
        $this->pais           = $pais;
        $this->ciudad         = $ciudad;
        $this->barrio         = $barrio;
        $this->direccion      = $direccion;
        $this->contrasenaHash = $contrasenaHash;
        $this->activo         = $activo;
    }

    public function isAdmin(): bool
    {
        return $this->rol === Role::Administrador;
    }

    public function isClient(): bool
    {
        return $this->rol === Role::Cliente;
    }

    public function verifyPassword(string $plainPassword): bool
    {
        if ($this->contrasenaHash === null || $this->contrasenaHash === '') {
            return false;
        }

        return password_verify($plainPassword, $this->contrasenaHash);
    }

    public function usesLegacyExampleHash(string $plainPassword): bool
    {
        return $this->contrasenaHash !== null
            && str_starts_with($this->contrasenaHash, '$2y$10$hashEjemplo')
            && $plainPassword === '123456';
    }

    public function toSessionArray(): array
    {
        return [
            'id_usuario' => $this->id,
            'nombre'     => $this->nombre,
            'apellido'   => $this->apellido,
            'correo'     => $this->correo,
            'rol'        => $this->rol->value,
        ];
    }

    public function toProfileArray(): array
    {
        return [
            'id_usuario' => $this->id,
            'nombre'     => $this->nombre,
            'apellido'   => $this->apellido,
            'correo'     => $this->correo,
            'telefono'   => $this->telefono,
            'pais'       => $this->pais,
            'ciudad'     => $this->ciudad,
            'barrio'     => $this->barrio,
            'direccion'  => $this->direccion,
            'rol'        => $this->rol->value,
        ];
    }

    public function toDeletedArray(): array
    {
        return [
            'id_usuario' => $this->id,
            'nombre'     => $this->nombre,
            'apellido'   => $this->apellido,
            'correo'     => $this->correo,
            'telefono'   => $this->telefono,
            'rol'        => $this->rol->value,
        ];
    }
}

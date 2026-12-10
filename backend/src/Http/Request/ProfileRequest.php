<?php

declare(strict_types=1);

namespace App\Http\Request;

use App\Domain\Exception\ValidationException;

/**
 * DTO validado para actualización de datos de perfil (compartido entre ProfileService y UserAdminService).
 */
final class ProfileRequest
{
    public function __construct(
        public readonly string $nombre,
        public readonly string $apellido,
        public readonly ?string $telefono,
        public readonly ?string $pais,
        public readonly ?string $ciudad,
        public readonly ?string $barrio,
        public readonly ?string $direccion
    ) {
    }

    public static function fromArray(array $params): self
    {
        $clean = static fn(string $key): string => isset($params[$key]) ? trim((string) $params[$key]) : '';

        $nombre    = $clean('nombre');
        $apellido  = $clean('apellido');
        $telefono  = $clean('telefono');
        $direccion = $clean('direccion');
        $pais      = $clean('pais');
        $ciudad    = $clean('ciudad');
        $barrio    = $clean('barrio');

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

        return new self(
            nombre: $nombre,
            apellido: $apellido,
            telefono: $telefono !== '' ? $telefono : null,
            pais: $pais !== '' ? $pais : null,
            ciudad: $ciudad !== '' ? $ciudad : null,
            barrio: $barrio !== '' ? $barrio : null,
            direccion: $direccion !== '' ? $direccion : null
        );
    }

    public function toArray(): array
    {
        return [
            'nombre'    => $this->nombre,
            'apellido'  => $this->apellido,
            'telefono'  => $this->telefono,
            'pais'      => $this->pais,
            'ciudad'    => $this->ciudad,
            'barrio'    => $this->barrio,
            'direccion' => $this->direccion,
        ];
    }
}

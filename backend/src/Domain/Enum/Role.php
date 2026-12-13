<?php

declare(strict_types=1);

namespace App\Domain\Enum;

/**
 * Roles disponibles para los usuarios del sistema.
 */
enum Role: string
{
    case Cliente = 'CLIENTE';
    case Administrador = 'ADMINISTRADOR';

    public function isAdmin(): bool
    {
        return $this === self::Administrador;
    }

    public function isClient(): bool
    {
        return $this === self::Cliente;
    }
}

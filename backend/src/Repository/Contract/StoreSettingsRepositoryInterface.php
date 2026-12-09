<?php

declare(strict_types=1);

namespace App\Repository\Contract;

use App\Domain\Entity\StoreSettings;

/**
 * Contrato de acceso a datos para la personalización de la tienda.
 */
interface StoreSettingsRepositoryInterface
{
    public function getPublic(): ?array;

    public function getAdmin(): ?array;

    public function save(StoreSettings $settings): void;
}

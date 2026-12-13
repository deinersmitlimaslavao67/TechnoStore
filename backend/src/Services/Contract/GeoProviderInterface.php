<?php

declare(strict_types=1);

namespace App\Services\Contract;

/**
 * Contrato para proveedores de datos geográficos (países y ciudades).
 */
interface GeoProviderInterface
{
    /**
     * @return string[]
     */
    public function getCountries(): array;

    /**
     * @return string[]
     */
    public function getCities(string $country, string $query): array;
}

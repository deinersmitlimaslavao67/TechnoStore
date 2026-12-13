<?php

declare(strict_types=1);

namespace App\Services;

use App\Http\Request\StoreSettingsRequest;

use App\Repository\Contract\StoreSettingsRepositoryInterface;

/**
 * Servicio de aplicación para la configuración pública y administrativa de la tienda.
 */
class StoreSettingsService
{
    public function __construct(private StoreSettingsRepositoryInterface $store)
    {
    }

    public function getPublic(): ?array
    {
        return $this->store->getPublic();
    }

    public function getAdmin(): ?array
    {
        return $this->store->getAdmin();
    }

    public function save(int $userId, StoreSettingsRequest $request): void
    {
        $this->store->save($request->toEntity($userId));
    }
}

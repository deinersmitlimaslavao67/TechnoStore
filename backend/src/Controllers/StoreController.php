<?php

namespace App\Controllers;

use App\Core\Response;
use App\Domain\Entity\StoreSettings;
use App\Repository\Contract\StoreSettingsRepositoryInterface;
use App\Services\AuthService;
use InvalidArgumentException;
use RuntimeException;

class StoreController
{
    public function __construct(
        private StoreSettingsRepositoryInterface $store,
        private AuthService $auth
    ) {
    }

    public function getPublic(): void
    {
        Response::json(['data' => $this->store->getPublic()]);
    }

    public function getAdmin(): void
    {
        $this->auth->needAdmin();
        Response::json(['data' => $this->store->getAdmin()]);
    }

    public function save(array $input): void
    {
        $user = $this->auth->needAdmin();
        try {
            $settings = StoreSettings::fromArray($input + ['id_usuario' => (int) $user['id_usuario']]);
            $this->store->save($settings);
        } catch (InvalidArgumentException | RuntimeException $e) {
            Response::error($e->getMessage(), (int) $e->getCode() ?: 400);
        }
        Response::json();
    }
}

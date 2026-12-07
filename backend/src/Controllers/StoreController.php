<?php

namespace App\Controllers;

use App\Core\Response;
use App\Models\StoreSettings;
use App\Services\AuthService;
use InvalidArgumentException;
use RuntimeException;

class StoreController
{
    public function __construct(private StoreSettings $store)
    {
    }

    public function getPublic(): void
    {
        Response::json(['data' => $this->store->getPublic()]);
    }

    public function getAdmin(): void
    {
        AuthService::needAdmin();
        Response::json(['data' => $this->store->getAdmin()]);
    }

    public function save(array $input): void
    {
        $user = AuthService::needAdmin();
        try {
            $this->store->save($input, (int)$user['id_usuario']);
        } catch (InvalidArgumentException | RuntimeException $e) {
            Response::error($e->getMessage(), (int)$e->getCode() ?: 400);
        }
        Response::json();
    }
}

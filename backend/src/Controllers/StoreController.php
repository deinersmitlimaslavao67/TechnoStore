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

<<<<<<< HEAD
    public function getPublic(): never
=======
    public function getPublic(): void
>>>>>>> ac77e2f4613a9f9e065796649c8536bea5ad63ee
    {
        Response::json(['data' => $this->store->getPublic()]);
    }

<<<<<<< HEAD
    public function getAdmin(): never
=======
    public function getAdmin(): void
>>>>>>> ac77e2f4613a9f9e065796649c8536bea5ad63ee
    {
        AuthService::needAdmin();
        Response::json(['data' => $this->store->getAdmin()]);
    }

<<<<<<< HEAD
    public function save(array $input): never
=======
    public function save(array $input): void
>>>>>>> ac77e2f4613a9f9e065796649c8536bea5ad63ee
    {
        $user = AuthService::needAdmin();
        try {
            $this->store->save($input, (int)$user['id_usuario']);
        } catch (InvalidArgumentException | RuntimeException $e) {
            Response::error($e->getMessage(), $e->getCode() ?: 400);
        }
        Response::json();
    }
}

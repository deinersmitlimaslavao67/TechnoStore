<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Services\AuthService;
use App\Http\Request\StoreSettingsRequest;
use App\Services\StoreSettingsService;

class StoreController
{
    public function __construct(
        private StoreSettingsService $store,
        private AuthService $auth
    ) {
    }

    public function getPublic(?Request $request = null): void
    {
        Response::json(['data' => $this->store->getPublic()]);
    }

    public function getAdmin(?Request $request = null): void
    {
        $this->auth->needAdmin();
        Response::json(['data' => $this->store->getAdmin()]);
    }

    public function save(Request $request): void
    {
        $user = $this->auth->needAdmin();
        $settingsRequest = StoreSettingsRequest::fromArray($request->all());
        $this->store->save((int) $user['id_usuario'], $settingsRequest);
        Response::json();
    }
}

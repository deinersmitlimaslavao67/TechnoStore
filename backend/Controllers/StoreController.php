<?php

class StoreController
{
    public function __construct(private StoreSettings $store)
    {
    }

    public function getPublic(): void
    {
        out(['data' => $this->store->getPublic()]);
    }

    public function getAdmin(): void
    {
        needAdmin();
        out(['data' => $this->store->getAdmin()]);
    }

    public function save(array $input): void
    {
        $user = needAdmin();
        try {
            $this->store->save($input, (int)$user['id_usuario']);
        } catch (InvalidArgumentException | RuntimeException $e) {
            fail($e->getMessage(), $e->getCode() ?: 400);
        }
        out();
    }
}

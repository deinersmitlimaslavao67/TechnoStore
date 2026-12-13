<?php

declare(strict_types=1);

use App\Domain\Enum\PaymentMethod;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Repository\Contract\CartRepositoryInterface;
use App\Services\CartService;
use App\Http\Request\CheckoutRequest;

final class FakeCartRepoForService implements CartRepositoryInterface
{
    public ?int $activeCartId = 55;
    public ?int $productStock = 3;
    public array $updated = [];
    public array $removed = [];

    public function findActiveCartId(int $userId): ?int
    {
        return $this->activeCartId;
    }

    public function getItems(int $userId): array
    {
        return [];
    }

    public function getShippingAddress(int $userId): array
    {
        return ['direccion' => 'Calle 10 # 20-30', 'pais' => 'Colombia', 'ciudad' => 'Cali', 'barrio' => 'Granada'];
    }

    public function addItem(int $userId, int $productId, int $quantity): void
    {
    }

    public function findActiveProductStock(int $productId): ?int
    {
        return $this->productStock;
    }

    public function updateItemQuantity(int $cartId, int $productId, int $quantity): void
    {
        $this->updated[] = [$cartId, $productId, $quantity];
    }

    public function removeItem(int $cartId, int $productId): void
    {
        $this->removed[] = [$cartId, $productId];
    }

    public function clear(int $userId): void
    {
    }
}

function testCheckoutRequestValidatesAddressAndPaymentMethod(): void
{
    $req = CheckoutRequest::fromArray([
        'pais_envio' => ' Colombia ',
        'ciudad_envio' => ' Bogotá ',
        'barrio_envio' => ' Usaquén ',
        'direccion_envio' => ' Carrera 7 # 120-10 ',
        'metodo_pago' => 'PSE',
    ]);

    assertSame('Colombia', $req->shippingAddress->country);
    assertSame('Bogotá', $req->shippingAddress->city);
    assertSame('Usaquén', $req->shippingAddress->neighborhood);
    assertSame('Carrera 7 # 120-10', $req->shippingAddress->street);
    assertSame(PaymentMethod::PSE, $req->paymentMethod);

    foreach ([
        ['pais_envio' => '', 'ciudad_envio' => 'Bogotá', 'barrio_envio' => 'Centro', 'direccion_envio' => 'Calle 10 # 1-2', 'metodo_pago' => 'PSE'],
        ['pais_envio' => 'Colombia', 'ciudad_envio' => 'Bogotá', 'barrio_envio' => 'Centro', 'direccion_envio' => '123', 'metodo_pago' => 'PSE'],
        ['pais_envio' => 'Colombia', 'ciudad_envio' => 'Bogotá', 'barrio_envio' => 'Centro', 'direccion_envio' => 'Calle 10 # 1-2', 'metodo_pago' => 'Bitcoins'],
    ] as $invalid) {
        $caught = false;
        try {
            CheckoutRequest::fromArray($invalid);
        } catch (ValidationException $e) {
            $caught = true;
            assertSame(0, $e->getCode());
        }
        assertSame(true, $caught);
    }
}

function testCartServiceUpdateItemQuantityThrowsDomainExceptionsWithoutHttpCodes(): void
{
    $repo = new FakeCartRepoForService();
    $cartService = new CartService($repo);

    $cartService->updateItemQuantity(1, 10, 2);
    assertSame([[55, 10, 2]], $repo->updated);

    $cartService->updateItemQuantity(1, 10, 0);
    assertSame([[55, 10]], $repo->removed);

    $stockExceeded = false;
    try {
        $cartService->updateItemQuantity(1, 10, 5);
    } catch (ValidationException $e) {
        $stockExceeded = true;
        assertSame(0, $e->getCode(), 'CartService::updateItemQuantity must not embed HTTP code');
    }
    assertSame(true, $stockExceeded);

    $repo->productStock = null;
    $notFound = false;
    try {
        $cartService->updateItemQuantity(1, 10, 1);
    } catch (NotFoundException $e) {
        $notFound = true;
        assertSame(0, $e->getCode(), 'CartService::updateItemQuantity must not embed HTTP code');
    }
    assertSame(true, $notFound);
}

testCheckoutRequestValidatesAddressAndPaymentMethod();
testCartServiceUpdateItemQuantityThrowsDomainExceptionsWithoutHttpCodes();

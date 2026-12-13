<?php

declare(strict_types=1);

use App\Domain\Enum\OrderStatus;
use App\Domain\Enum\PaymentMethod;
use App\Domain\Event\EventDispatcher;
use App\Domain\Event\OrderStatusChanged;
use App\Domain\Exception\ForbiddenException;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Repository\Contract\CartRepositoryInterface;
use App\Repository\Contract\OrderRepositoryInterface;
use App\Repository\Contract\TransactionManagerInterface;
use App\Http\Request\CheckoutRequest;
use App\Services\Contract\OrderNotifierInterface;
use App\Services\OrderService;
use App\Services\OrderStatusNotificationListener;
use App\Services\Contract\WalletServiceInterface;

final class FakeTransactionManager implements TransactionManagerInterface
{
    /** @var list<string> */
    public array $timeline = [];

    public function transaction(callable $callback): mixed
    {
        $this->timeline[] = 'begin';
        try {
            $result = $callback();
            $this->timeline[] = 'commit';
            return $result;
        } catch (Throwable $e) {
            $this->timeline[] = 'rollback';
            throw $e;
        }
    }
}

final class FakeOrderRepository implements OrderRepositoryInterface
{
    public array $orders = [];
    public array $itemsByOrder = [];
    public array $stock = [];
    public bool $pricesFrozen = false;
    public array $restoredOrders = [];

    public function listByUser(int $userId): array
    {
        return array_values(array_filter(
            $this->orders,
            static fn(array $row): bool => (int) $row['id_usuario'] === $userId
        ));
    }

    public function listAllForAdmin(): array
    {
        return array_values($this->orders);
    }

    public function belongsToUser(int $orderId, int $userId): bool
    {
        return isset($this->orders[$orderId]) && (int) $this->orders[$orderId]['id_usuario'] === $userId;
    }

    public function getDetailItems(int $orderId): array
    {
        return $this->itemsByOrder[$orderId] ?? [];
    }

    public function findForUpdate(int $orderId, ?int $userId = null): ?array
    {
        $order = $this->orders[$orderId] ?? null;
        if ($order === null) {
            return null;
        }
        if ($userId !== null && (int) $order['id_usuario'] !== $userId) {
            return null;
        }

        return $order;
    }

    public function getItemsForUpdate(int $orderId): array
    {
        return array_map(function (array $item): array {
            $pid = (int) $item['id_producto'];
            $item['stock'] = $this->stock[$pid] ?? ($item['stock'] ?? 0);
            return $item;
        }, $this->itemsByOrder[$orderId] ?? []);
    }

    public function deductProductStock(int $productId, int $quantity): void
    {
        $this->stock[$productId] = ($this->stock[$productId] ?? 0) - $quantity;
    }

    public function restoreStockForOrder(int $orderId): void
    {
        $this->restoredOrders[] = $orderId;
        foreach ($this->itemsByOrder[$orderId] ?? [] as $item) {
            $pid = (int) $item['id_producto'];
            $this->stock[$pid] = ($this->stock[$pid] ?? 0) + (int) $item['cantidad'];
        }
    }

    public function freezeItemPrices(int $orderId): void
    {
        $this->pricesFrozen = true;
    }

    public function markConfirmed(
        int $orderId,
        string $estado,
        string $metodoPago,
        string $direccion,
        string $pais,
        string $ciudad,
        string $barrio
    ): void {
        $this->orders[$orderId]['estado'] = $estado;
        $this->orders[$orderId]['metodo_pago'] = $metodoPago;
        $this->orders[$orderId]['direccion_envio'] = $direccion;
        $this->orders[$orderId]['pais_envio'] = $pais;
        $this->orders[$orderId]['ciudad_envio'] = $ciudad;
        $this->orders[$orderId]['barrio_envio'] = $barrio;
    }

    public function updateStatus(int $orderId, string $estado): void
    {
        $this->orders[$orderId]['estado'] = $estado;
    }

    public function calculateTotal(int $orderId): float
    {
        $total = 0.0;
        foreach ($this->itemsByOrder[$orderId] ?? [] as $item) {
            $total += (float) $item['precio'] * (int) $item['cantidad'];
        }

        return $total;
    }
}

final class FakeCartRepository implements CartRepositoryInterface
{
    public ?int $activeCartId = null;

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
        return ['direccion' => '', 'pais' => '', 'ciudad' => '', 'barrio' => ''];
    }

    public function addItem(int $userId, int $productId, int $quantity): void
    {
    }

    public function findActiveProductStock(int $productId): ?int
    {
        return null;
    }

    public function updateItemQuantity(int $cartId, int $productId, int $quantity): void
    {
    }

    public function removeItem(int $cartId, int $productId): void
    {
    }

    public function clear(int $userId): void
    {
    }
}

final class FakeWalletService implements WalletServiceInterface
{
    public array $movements = [];
    public array $refundedOrders = [];
    public float $balance = 500000.0;

    public function getSaldo(int $userId): float
    {
        return $this->balance;
    }

    public function moverSaldo(int $userId, string $tipo, float $monto, ?int $idPedido = null): array
    {
        $this->balance -= $monto;
        $this->movements[] = compact('userId', 'tipo', 'monto', 'idPedido');

        return ['id' => 99, 'saldo' => $this->balance];
    }

    public function recargar(int $userId, mixed $montoRaw): array
    {
        return ['id' => 1, 'saldo' => $this->balance];
    }

    public function emitirComprobante(int $idPedido, int $userId, int $idTransaccion, float $monto): string
    {
        return 'COMP-' . $idPedido . '-' . $idTransaccion;
    }

    public function reembolsarPedido(int $idPedido): void
    {
        $this->refundedOrders[] = $idPedido;
    }

    public function getMovimientos(int $userId): array
    {
        return [];
    }

    public function getComprobante(int $idPedido, int $requestUserId, bool $isAdmin): array
    {
        return [];
    }
}

final class FakeOrderNotifier implements OrderNotifierInterface
{
    /** @var list<int> */
    public array $notifiedOrders = [];

    public function __construct(private FakeTransactionManager $tx, private bool $returnValue = true)
    {
    }

    public function notifyOrder(int $orderId): bool
    {
        $this->tx->timeline[] = "notifyOrder:{$orderId}";
        $this->notifiedOrders[] = $orderId;
        return $this->returnValue;
    }
}

function assertSame(mixed $expected, mixed $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(
            ($message !== '' ? $message . ': ' : '')
            . 'Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true)
        );
    }
}

function testConfirmOrderWithDigitalPaymentAndPostCommitEvent(): void
{
    $orders = new FakeOrderRepository();
    $orders->stock = [1 => 10];
    $orders->orders[10] = [
        'id_pedido' => 10,
        'id_usuario' => 5,
        'estado' => OrderStatus::Carrito->value,
    ];
    $orders->itemsByOrder[10] = [
        ['id_producto' => 1, 'nombre' => 'Teclado', 'precio' => 120000.0, 'cantidad' => 2],
    ];

    $carts = new FakeCartRepository();
    $carts->activeCartId = 10;

    $tx = new FakeTransactionManager();
    $wallet = new FakeWalletService();
    $notifier = new FakeOrderNotifier($tx, true);

    /** @var list<OrderStatusChanged> $events */
    $events = [];
    $dispatcher = new EventDispatcher();
    $dispatcher->listen(OrderStatusChanged::class, new OrderStatusNotificationListener($notifier));
    $dispatcher->listen(OrderStatusChanged::class, static function (OrderStatusChanged $event) use (&$events): void {
        $events[] = $event;
    });

    $service = new OrderService($orders, $carts, $tx, $wallet, $dispatcher);

    $request = CheckoutRequest::fromArray([
        'pais_envio' => 'Colombia',
        'ciudad_envio' => 'Bogotá',
        'barrio_envio' => 'Chapinero',
        'direccion_envio' => 'Calle 50 # 10-20',
        'metodo_pago' => PaymentMethod::DineroDigital->value,
    ]);

    $res = $service->confirmOrder(5, $request);

    assertSame(10, $res['id_pedido']);
    assertSame(true, $res['correo_enviado']);
    assertSame('COMP-10-99', $res['comprobante']);
    assertSame(260000.0, $res['saldo']);
    assertSame(OrderStatus::Pagado->value, $orders->orders[10]['estado']);
    assertSame(8, $orders->stock[1]);
    assertSame(true, $orders->pricesFrozen);
    assertSame(['begin', 'commit', 'notifyOrder:10'], $tx->timeline, 'Notification must run strictly after commit');
    assertSame(1, count($events));
    assertSame(OrderStatus::Carrito, $events[0]->previousStatus);
    assertSame(OrderStatus::Pagado, $events[0]->newStatus);
}

function testRollbackPreventsOrderStatusChangedNotification(): void
{
    $orders = new FakeOrderRepository();
    $orders->stock = [1 => 1];
    $orders->orders[12] = [
        'id_pedido' => 12,
        'id_usuario' => 5,
        'estado' => OrderStatus::Carrito->value,
    ];
    $orders->itemsByOrder[12] = [
        ['id_producto' => 1, 'nombre' => 'Mouse', 'precio' => 50000.0, 'cantidad' => 3],
    ];

    $carts = new FakeCartRepository();
    $carts->activeCartId = 12;

    $tx = new FakeTransactionManager();
    $wallet = new FakeWalletService();
    $notifier = new FakeOrderNotifier($tx, true);

    $dispatcher = new EventDispatcher();
    $dispatcher->listen(OrderStatusChanged::class, new OrderStatusNotificationListener($notifier));
    $service = new OrderService($orders, $carts, $tx, $wallet, $dispatcher);

    $thrown = false;
    try {
        $service->confirmOrder(5, [
            'pais_envio' => 'Colombia',
            'ciudad_envio' => 'Medellín',
            'barrio_envio' => 'Laureles',
            'direccion_envio' => 'Circular 1 # 70-15',
            'metodo_pago' => PaymentMethod::Contraentrega->value,
        ]);
    } catch (ValidationException $e) {
        $thrown = true;
        assertSame(0, $e->getCode(), 'Domain ValidationException must not carry HTTP codes');
    }

    assertSame(true, $thrown);
    assertSame(['begin', 'rollback'], $tx->timeline);
    assertSame([], $notifier->notifiedOrders, 'No email should be sent after rollback');
}

function testAdminStatusTransitionUsesOrderStatusEnumAndRestoresOnCancel(): void
{
    $orders = new FakeOrderRepository();
    $orders->stock = [3 => 4];
    $orders->orders[20] = [
        'id_pedido' => 20,
        'id_usuario' => 7,
        'estado' => OrderStatus::Pagado->value,
        'metodo_pago' => PaymentMethod::DineroDigital->value,
    ];
    $orders->itemsByOrder[20] = [
        ['id_producto' => 3, 'nombre' => 'SSD', 'precio' => 200000.0, 'cantidad' => 2],
    ];

    $carts = new FakeCartRepository();
    $tx = new FakeTransactionManager();
    $wallet = new FakeWalletService();
    $notifier = new FakeOrderNotifier($tx, true);

    $dispatcher = new EventDispatcher();
    $dispatcher->listen(OrderStatusChanged::class, new OrderStatusNotificationListener($notifier));
    $service = new OrderService($orders, $carts, $tx, $wallet, $dispatcher);

    assertSame(true, $service->canTransition(OrderStatus::Pagado, OrderStatus::Enviado));
    assertSame(false, $service->canTransition(OrderStatus::Entregado, OrderStatus::Cancelado));

    $sent = $service->changeStatusByAdmin(20, OrderStatus::Cancelado);
    assertSame(true, $sent);
    assertSame(OrderStatus::Cancelado->value, $orders->orders[20]['estado']);
    assertSame(6, $orders->stock[3]);
    assertSame([20], $wallet->refundedOrders);
    assertSame(['begin', 'commit', 'notifyOrder:20'], $tx->timeline);

    $forbidden = false;
    try {
        $service->getOrderDetail(20, 999, false);
    } catch (ForbiddenException) {
        $forbidden = true;
    }
    assertSame(true, $forbidden);

    $notFound = false;
    try {
        $service->cancelByUser(999, 7);
    } catch (NotFoundException $e) {
        $notFound = true;
        assertSame(0, $e->getCode());
    }
    assertSame(true, $notFound);
}

testConfirmOrderWithDigitalPaymentAndPostCommitEvent();
testRollbackPreventsOrderStatusChangedNotification();
testAdminStatusTransitionUsesOrderStatusEnumAndRestoresOnCancel();

<?php

declare(strict_types=1);

namespace Tests;

use App\Domain\Enum\TransactionType;
use App\Domain\Exception\InsufficientFundsException;
use App\Domain\Exception\ValidationException;
use App\Repository\Contract\TransactionManagerInterface;
use App\Repository\Contract\WalletRepositoryInterface;
use App\Services\WalletService;
use PHPUnit\Framework\TestCase;

final class WalletServiceTest extends TestCase
{
    private function createService(float $initialBalance = 100000.0, float $dailyLimit = 20000000.0): array
    {
        $repo = new class ($initialBalance) implements WalletRepositoryInterface {
            public float $balance;
            public float $dailyTotal = 0.0;
            public array $transactions = [];
            public array $receipts = [];
            public bool $refunded = false;
            public ?array $paymentTx = null;

            public function __construct(float $initialBalance)
            {
                $this->balance = $initialBalance;
            }

            public function getBalance(int $userId): float { return $this->balance; }
            public function getBalanceForUpdate(int $userId): ?float { return $this->balance; }
            public function getDailyRechargeTotal(int $userId): float { return $this->dailyTotal; }
            public function adjustBalance(int $userId, float $delta): void { $this->balance = round($this->balance + $delta, 2); }
            public function insertTransaction(int $userId, ?int $orderId, TransactionType $type, float $amount, float $balanceBefore, float $balanceAfter): int
            {
                $id = count($this->transactions) + 1;
                $this->transactions[] = compact('id', 'userId', 'orderId', 'type', 'amount', 'balanceBefore', 'balanceAfter');
                if ($type === TransactionType::Recarga) {
                    $this->dailyTotal += $amount;
                }
                if ($type === TransactionType::Pago) {
                    $this->paymentTx = ['id_usuario' => $userId, 'monto' => $amount];
                }
                if ($type === TransactionType::Reembolso) {
                    $this->refunded = true;
                }
                return $id;
            }
            public function insertReceipt(int $orderId, int $userId, int $transactionId, float $amount): int
            {
                $id = count($this->receipts) + 1;
                $this->receipts[$id] = ['orderId' => $orderId, 'number' => ''];
                return $id;
            }
            public function setReceiptNumber(int $receiptId, string $number): void { $this->receipts[$receiptId]['number'] = $number; }
            public function findPaymentTransactionForOrder(int $orderId): ?array { return $this->paymentTx; }
            public function hasRefundForOrder(int $orderId): bool { return $this->refunded; }
            public function listMovementsByUser(int $userId): array { return $this->transactions; }
            public function findReceiptByOrder(int $orderId): ?array { return null; }
            public function getOrderItemsForReceipt(int $orderId): array { return []; }
        };

        $tx = new class () implements TransactionManagerInterface {
            public function transaction(callable $callback): mixed
            {
                return $callback();
            }
        };

        return [new WalletService($repo, $tx, null, $dailyLimit), $repo];
    }

    public function testRechargeAddsBalanceAndRejectsInvalidAmounts(): void
    {
        [$service, $repo] = $this->createService(50000.0);
        $res = $service->recargar(1, 25000);
        self::assertSame(75000.0, $res['saldo']);
        self::assertSame(75000.0, $repo->balance);

        $this->expectException(ValidationException::class);
        $service->recargar(1, -500);
    }

    public function testPaymentThrowsInsufficientFundsWhenBalanceTooLow(): void
    {
        [$service] = $this->createService(10000.0);
        $this->expectException(InsufficientFundsException::class);
        $service->moverSaldo(1, TransactionType::Pago->value, 50000.0, 99);
    }

    public function testRefundIsIdempotent(): void
    {
        [$service, $repo] = $this->createService(100000.0);
        $service->moverSaldo(1, TransactionType::Pago->value, 40000.0, 10);
        self::assertSame(60000.0, $repo->balance);

        $service->reembolsarPedido(10);
        self::assertSame(100000.0, $repo->balance);

        // Second refund must not duplicate credit
        $service->reembolsarPedido(10);
        self::assertSame(100000.0, $repo->balance);
    }

    public function testReceiptGenerationFormatsSequentialCode(): void
    {
        [$service] = $this->createService(100000.0);
        $num = $service->emitirComprobante(10, 1, 1, 40000.0);
        self::assertSame('COMP-000001', $num);
    }
}

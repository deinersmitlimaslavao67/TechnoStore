<?php

declare(strict_types=1);

namespace App\Services;

use App\Services\Contract\WalletServiceInterface;

use App\Domain\Entity\Wallet;
use App\Domain\Enum\TransactionType;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Repository\Contract\TransactionManagerInterface;
use App\Repository\Contract\WalletRepositoryInterface;
use LogicException;

/**
 * Servicio instanciable de billetera digital: recargas, pagos, reembolsos, movimientos y comprobantes.
 */
class WalletService implements WalletServiceInterface
{
    public const RECARGA_MAX        = 10000000.0;
    public const TOPE_DIARIO_DEFAULT = 20000000.0;

    private ReceiptNumberGenerator $receiptGenerator;

    public function __construct(
        private WalletRepositoryInterface $wallets,
        private TransactionManagerInterface $transactions,
        ?ReceiptNumberGenerator $receiptGenerator = null,
        private float $dailyRechargeLimit = self::TOPE_DIARIO_DEFAULT,
        private float $maxRechargePerOperation = self::RECARGA_MAX
    ) {
        $this->receiptGenerator = $receiptGenerator ?? new ReceiptNumberGenerator();
    }

    public function getSaldo(int $userId): float
    {
        return $this->wallets->getBalance($userId);
    }

    /**
     * Suma o resta saldo y registra el movimiento. Debe ejecutarse dentro de una transacción.
     *
     * @return array{id: int, saldo: float}
     */
    public function moverSaldo(int $userId, string $tipo, float $monto, ?int $idPedido = null): array
    {
        $txType = TransactionType::tryFrom($tipo);
        if ($txType === null) {
            throw new LogicException('Tipo de movimiento inválido');
        }

        $monto = round($monto, 2);
        if ($monto <= 0) {
            throw new ValidationException('Monto inválido');
        }

        $antes = $this->wallets->getBalanceForUpdate($userId);
        if ($antes === null) {
            throw new NotFoundException('Usuario no encontrado');
        }

        $wallet = new Wallet($userId, $antes);
        $despues = $txType->isDebit() ? $wallet->debit($monto) : $wallet->credit($monto);
        $delta = round($despues - $antes, 2);

        $this->wallets->adjustBalance($userId, $delta);
        $id = $this->wallets->insertTransaction($userId, $idPedido, $txType, $monto, $antes, $despues);

        return [
            'id'    => $id,
            'saldo' => $despues,
        ];
    }

    /**
     * @return array{id: int, saldo: float}
     */
    public function recargar(int $userId, mixed $montoRaw): array
    {
        if (!is_numeric($montoRaw)) {
            throw new ValidationException('Escribe un monto válido');
        }
        $monto = round((float) $montoRaw, 2);
        if ($monto <= 0) {
            throw new ValidationException('El monto debe ser mayor que cero');
        }
        if ($monto > $this->maxRechargePerOperation) {
            throw new ValidationException(
                'La recarga máxima por operación es $' . number_format($this->maxRechargePerOperation, 0, ',', '.')
            );
        }

        $acumuladoHoy = $this->wallets->getDailyRechargeTotal($userId);
        if ($this->dailyRechargeLimit > 0 && round($acumuladoHoy + $monto, 2) > $this->dailyRechargeLimit) {
            throw new ValidationException(
                'Superaste el tope diario de recarga ($' . number_format($this->dailyRechargeLimit, 0, ',', '.') . ')'
            );
        }

        return $this->transactions->transaction(
            fn() => $this->moverSaldo($userId, TransactionType::Recarga->value, $monto)
        );
    }

    public function emitirComprobante(int $idPedido, int $userId, int $idTransaccion, float $monto): string
    {
        $id     = $this->wallets->insertReceipt($idPedido, $userId, $idTransaccion, $monto);
        $numero = $this->receiptGenerator->generate($id);
        $this->wallets->setReceiptNumber($id, $numero);

        return $numero;
    }

    public function reembolsarPedido(int $idPedido): void
    {
        $pago = $this->wallets->findPaymentTransactionForOrder($idPedido);
        if (!$pago) {
            return;
        }
        if ($this->wallets->hasRefundForOrder($idPedido)) {
            return;
        }

        $this->moverSaldo(
            (int) $pago['id_usuario'],
            TransactionType::Reembolso->value,
            (float) $pago['monto'],
            $idPedido
        );
    }

    public function getMovimientos(int $userId): array
    {
        return $this->wallets->listMovementsByUser($userId);
    }

    public function getComprobante(int $idPedido, int $requestUserId, bool $isAdmin): array
    {
        $c = $this->wallets->findReceiptByOrder($idPedido);
        if (!$c || (!$isAdmin && (int) $c['id_usuario'] !== $requestUserId)) {
            throw new NotFoundException('Comprobante no encontrado');
        }

        unset($c['id_usuario']);
        $c['items'] = $this->wallets->getOrderItemsForReceipt($idPedido);

        return $c;
    }
}

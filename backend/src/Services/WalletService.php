<?php

namespace App\Services;

use App\Domain\Enum\TransactionType;
use App\Domain\Exception\InsufficientFundsException;
use App\Domain\Exception\NotFoundException;
use App\Domain\Exception\ValidationException;
use App\Domain\ValueObject\Money;
use App\Repository\Contract\WalletRepositoryInterface;
use App\Repository\Pdo\TransactionManager;
use LogicException;

/**
 * Servicio de billetera digital: recargas, pagos, reembolsos, movimientos y comprobantes.
 */
class WalletService
{
    public const RECARGA_MAX = 10000000;

    public function __construct(
        private WalletRepositoryInterface $wallets,
        private TransactionManager $transactions
    ) {
    }

    public function getSaldo(int $userId): float
    {
        return $this->wallets->getBalance($userId);
    }

    /**
     * Suma o resta saldo y registra el movimiento. Debe ejecutarse dentro de una transacción PDO.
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

        $delta = $txType->isDebit() ? -$monto : $monto;
        if (round($antes + $delta, 2) < 0) {
            throw new InsufficientFundsException(
                'Saldo digital insuficiente: tienes ' . Money::fromFloat($antes)->formatCop()
                . ' y el pedido cuesta ' . Money::fromFloat($monto)->formatCop()
            );
        }

        $this->wallets->adjustBalance($userId, $delta);
        $despues = $this->wallets->getBalance($userId);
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
            throw new InvalidArgumentException('Escribe un monto válido', 400);
        }
        $monto = round((float) $montoRaw, 2);
        if ($monto <= 0) {
            throw new InvalidArgumentException('El monto debe ser mayor que cero', 400);
        }
        if ($monto > self::RECARGA_MAX) {
            throw new InvalidArgumentException(
                'La recarga máxima por operación es $' . number_format(self::RECARGA_MAX, 0, ',', '.'),
                400
            );
        }

        return $this->transactions->transaction(
            fn() => $this->moverSaldo($userId, TransactionType::Recarga->value, $monto)
        );
    }

    public function emitirComprobante(int $idPedido, int $userId, int $idTransaccion, float $monto): string
    {
        $id = $this->wallets->insertReceipt($idPedido, $userId, $idTransaccion, $monto);
        $numero = 'COMP-' . str_pad((string) $id, 6, '0', STR_PAD_LEFT);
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

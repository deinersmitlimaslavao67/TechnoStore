<?php

declare(strict_types=1);

namespace App\Repository\Pdo;

use App\Domain\Enum\TransactionType;
use App\Repository\Contract\WalletRepositoryInterface;

/**
 * Implementación PDO del repositorio de billetera digital, movimientos y comprobantes.
 */
class PdoWalletRepository extends BaseRepository implements WalletRepositoryInterface
{
    public function getBalance(int $userId): float
    {
        $row = $this->fetchOne('SELECT saldo_digital FROM usuario WHERE id_usuario = ?', [$userId]);

        return (float) ($row['saldo_digital'] ?? 0);
    }

    public function getBalanceForUpdate(int $userId): ?float
    {
        $row = $this->fetchOne('SELECT saldo_digital FROM usuario WHERE id_usuario = ? FOR UPDATE', [$userId]);

        return $row !== null ? (float) $row['saldo_digital'] : null;
    }

    public function getDailyRechargeTotal(int $userId): float
    {
        $row = $this->fetchOne(
            'SELECT COALESCE(SUM(monto), 0) AS total
             FROM transaccion_digital
             WHERE id_usuario = ? AND tipo = ? AND DATE(fecha) = CURDATE()',
            [$userId, TransactionType::Recarga->value]
        );

        return (float) ($row['total'] ?? 0);
    }

    public function adjustBalance(int $userId, float $delta): void
    {
        $this->execute('UPDATE usuario SET saldo_digital = saldo_digital + ? WHERE id_usuario = ?', [$delta, $userId]);
    }

    public function insertTransaction(
        int $userId,
        ?int $orderId,
        TransactionType $type,
        float $amount,
        float $balanceBefore,
        float $balanceAfter
    ): int {
        $this->execute(
            'INSERT INTO transaccion_digital (id_usuario, id_pedido, tipo, monto, saldo_anterior, saldo_posterior) VALUES (?,?,?,?,?,?)',
            [$userId, $orderId, $type->value, $amount, $balanceBefore, $balanceAfter]
        );

        return $this->lastInsertId();
    }

    public function insertReceipt(int $orderId, int $userId, int $transactionId, float $amount): int
    {
        $this->execute(
            'INSERT INTO comprobante (id_pedido, id_usuario, id_transaccion, monto) VALUES (?,?,?,?)',
            [$orderId, $userId, $transactionId, $amount]
        );

        return $this->lastInsertId();
    }

    public function setReceiptNumber(int $receiptId, string $number): void
    {
        $this->execute('UPDATE comprobante SET numero = ? WHERE id_comprobante = ?', [$number, $receiptId]);
    }

    public function findPaymentTransactionForOrder(int $orderId): ?array
    {
        return $this->fetchOne(
            'SELECT id_usuario, monto FROM transaccion_digital WHERE id_pedido = ? AND tipo = ? LIMIT 1',
            [$orderId, TransactionType::Pago->value]
        );
    }

    public function hasRefundForOrder(int $orderId): bool
    {
        return $this->fetchOne(
            'SELECT 1 FROM transaccion_digital WHERE id_pedido = ? AND tipo = ?',
            [$orderId, TransactionType::Reembolso->value]
        ) !== null;
    }

    public function listMovementsByUser(int $userId): array
    {
        return $this->fetchAll(
            'SELECT t.id_transaccion, t.tipo, t.monto, t.saldo_anterior, t.saldo_posterior, t.fecha, t.id_pedido, c.numero AS comprobante
             FROM transaccion_digital t
             LEFT JOIN comprobante c ON c.id_transaccion = t.id_transaccion
             WHERE t.id_usuario = ?
             ORDER BY t.id_transaccion DESC
             LIMIT 50',
            [$userId]
        );
    }

    public function findReceiptByOrder(int $orderId): ?array
    {
        return $this->fetchOne(
            "SELECT c.numero, c.monto, c.fecha_emision, c.id_pedido, c.id_usuario, pe.metodo_pago, pe.estado,
                    CONCAT(us.nombre, ' ', us.apellido) AS cliente, us.correo
             FROM comprobante c
             JOIN pedido pe ON pe.id_pedido = c.id_pedido
             JOIN usuario us ON us.id_usuario = c.id_usuario
             WHERE c.id_pedido = ?",
            [$orderId]
        );
    }

    public function getOrderItemsForReceipt(int $orderId): array
    {
        return $this->fetchAll(
            'SELECT pr.nombre AS producto, d.cantidad, d.precio_unitario, d.cantidad * d.precio_unitario AS subtotal
             FROM detalle_pedido d
             JOIN producto pr ON pr.id_producto = d.id_producto
             WHERE d.id_pedido = ?
             ORDER BY d.id_detalle',
            [$orderId]
        );
    }
}

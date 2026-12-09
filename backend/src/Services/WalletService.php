<?php

namespace App\Services;

use App\Core\Database;
use App\Core\Response;
use App\Domain\Enum\PaymentMethod;
use App\Domain\Enum\TransactionType;
use App\Domain\ValueObject\Money;
use LogicException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Servicio de billetera digital: recargas, pagos, reembolsos, movimientos y comprobantes.
 */
class WalletService
{
    public const RECARGA_MAX = 10000000;

    public static function digitalPaymentMethod(): PaymentMethod
    {
        return PaymentMethod::DineroDigital;
    }

    private static function pdo(): PDO
    {
        $pdo = Database::getConnection();
        if (!($pdo instanceof PDO)) {
            throw new RuntimeException('No hay conexión disponible con la base de datos.');
        }
        return $pdo;
    }

    private static function query(string $sql, array $params = []): array
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($params);
        $rows = $st->columnCount() ? $st->fetchAll() : [];
        $st->closeCursor();
        return $rows;
    }

    public static function transaction(callable $callback): mixed
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $result = $callback();
            $pdo->commit();
            return $result;
        } catch (Throwable $e) {
            $pdo->rollBack();
            if ($e instanceof RuntimeException) {
                Response::error($e->getMessage());
            }
            throw $e;
        }
    }

    public static function getSaldo(int $userId): float
    {
        return (float) (self::query('SELECT saldo_digital FROM usuario WHERE id_usuario = ?', [$userId])[0]['saldo_digital'] ?? 0);
    }

    /**
     * Suma o resta saldo y registra el movimiento. Debe usarse dentro de una transacción PDO.
     *
     * @return array{id: int, saldo: float}
     */
    public static function moverSaldo(int $userId, string $tipo, float $monto, ?int $idPedido = null): array
    {
        $txType = TransactionType::tryFrom($tipo);
        if ($txType === null) {
            throw new LogicException('Tipo de movimiento inválido');
        }
        $monto = round($monto, 2);
        if ($monto <= 0) {
            throw new RuntimeException('Monto inválido');
        }

        $fila = self::query('SELECT saldo_digital FROM usuario WHERE id_usuario = ? FOR UPDATE', [$userId])[0] ?? null;
        if (!$fila) {
            throw new RuntimeException('Usuario no encontrado');
        }

        $antes = (float) $fila['saldo_digital'];
        $delta = $txType->isDebit() ? -$monto : $monto;
        if (round($antes + $delta, 2) < 0) {
            throw new RuntimeException(
                'Saldo digital insuficiente: tienes ' . Money::fromFloat($antes)->formatCop()
                . ' y el pedido cuesta ' . Money::fromFloat($monto)->formatCop()
            );
        }

        self::query('UPDATE usuario SET saldo_digital = saldo_digital + ? WHERE id_usuario = ?', [$delta, $userId]);
        $despues = (float) self::query('SELECT saldo_digital FROM usuario WHERE id_usuario = ?', [$userId])[0]['saldo_digital'];

        self::query(
            'INSERT INTO transaccion_digital (id_usuario, id_pedido, tipo, monto, saldo_anterior, saldo_posterior) VALUES (?,?,?,?,?,?)',
            [$userId, $idPedido, $txType->value, $monto, $antes, $despues]
        );

        return [
            'id'    => (int) self::pdo()->lastInsertId(),
            'saldo' => $despues,
        ];
    }

    /**
     * @return array{id: int, saldo: float}
     */
    public static function recargar(int $userId, mixed $montoRaw): array
    {
        if (!is_numeric($montoRaw)) {
            Response::error('Escribe un monto válido');
        }
        $monto = round((float) $montoRaw, 2);
        if ($monto <= 0) {
            Response::error('El monto debe ser mayor que cero');
        }
        if ($monto > self::RECARGA_MAX) {
            Response::error('La recarga máxima por operación es $' . number_format(self::RECARGA_MAX, 0, ',', '.'));
        }

        return self::transaction(fn() => self::moverSaldo($userId, TransactionType::Recarga->value, $monto));
    }

    public static function emitirComprobante(int $idPedido, int $userId, int $idTransaccion, float $monto): string
    {
        self::query(
            'INSERT INTO comprobante (id_pedido, id_usuario, id_transaccion, monto) VALUES (?,?,?,?)',
            [$idPedido, $userId, $idTransaccion, $monto]
        );
        $id = (int) self::pdo()->lastInsertId();
        $numero = 'COMP-' . str_pad((string) $id, 6, '0', STR_PAD_LEFT);
        self::query('UPDATE comprobante SET numero = ? WHERE id_comprobante = ?', [$numero, $id]);
        return $numero;
    }

    public static function reembolsarPedido(int $idPedido): void
    {
        $pago = self::query(
            'SELECT id_usuario, monto FROM transaccion_digital WHERE id_pedido = ? AND tipo = ? LIMIT 1',
            [$idPedido, TransactionType::Pago->value]
        )[0] ?? null;
        if (!$pago) {
            return;
        }
        if (!empty(self::query('SELECT 1 FROM transaccion_digital WHERE id_pedido = ? AND tipo = ?', [$idPedido, TransactionType::Reembolso->value]))) {
            return;
        }
        self::moverSaldo((int) $pago['id_usuario'], TransactionType::Reembolso->value, (float) $pago['monto'], $idPedido);
    }

    public static function getMovimientos(int $userId): array
    {
        return self::query(
            'SELECT t.id_transaccion, t.tipo, t.monto, t.saldo_anterior, t.saldo_posterior, t.fecha, t.id_pedido, c.numero AS comprobante
             FROM transaccion_digital t LEFT JOIN comprobante c ON c.id_transaccion = t.id_transaccion
             WHERE t.id_usuario = ? ORDER BY t.id_transaccion DESC LIMIT 50',
            [$userId]
        );
    }

    public static function getComprobante(int $idPedido, int $requestUserId, bool $isAdmin): array
    {
        $c = self::query(
            "SELECT c.numero, c.monto, c.fecha_emision, c.id_pedido, c.id_usuario, pe.metodo_pago, pe.estado,
                    CONCAT(us.nombre, ' ', us.apellido) AS cliente, us.correo
             FROM comprobante c
             JOIN pedido pe ON pe.id_pedido = c.id_pedido
             JOIN usuario us ON us.id_usuario = c.id_usuario
             WHERE c.id_pedido = ?",
            [$idPedido]
        )[0] ?? null;

        if (!$c || (!$isAdmin && (int) $c['id_usuario'] !== $requestUserId)) {
            Response::error('Comprobante no encontrado', 404);
        }

        unset($c['id_usuario']);
        $c['items'] = self::query(
            'SELECT pr.nombre AS producto, d.cantidad, d.precio_unitario, d.cantidad * d.precio_unitario AS subtotal
             FROM detalle_pedido d JOIN producto pr ON pr.id_producto = d.id_producto
             WHERE d.id_pedido = ? ORDER BY d.id_detalle',
            [$idPedido]
        );

        return $c;
    }
}

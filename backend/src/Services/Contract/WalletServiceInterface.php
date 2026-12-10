<?php

declare(strict_types=1);

namespace App\Services\Contract;

/**
 * Contrato del servicio de billetera digital para pagos, reembolsos, recargas y consultas.
 */
interface WalletServiceInterface
{
    public function getSaldo(int $userId): float;

    /**
     * @return array{id: int, saldo: float}
     */
    public function moverSaldo(int $userId, string $tipo, float $monto, ?int $idPedido = null): array;

    /**
     * @return array{id: int, saldo: float}
     */
    public function recargar(int $userId, mixed $montoRaw): array;

    public function emitirComprobante(int $idPedido, int $userId, int $idTransaccion, float $monto): string;

    public function reembolsarPedido(int $idPedido): void;

    public function getMovimientos(int $userId): array;

    public function getComprobante(int $idPedido, int $requestUserId, bool $isAdmin): array;
}

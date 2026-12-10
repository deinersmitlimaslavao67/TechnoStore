<?php

declare(strict_types=1);

namespace App\Domain\Event;

/**
 * Contrato para registrar listeners y despachar eventos de dominio.
 */
interface EventDispatcherInterface
{
    public function listen(string $eventClass, callable $listener): void;

    /**
     * @return array<int, mixed> Resultados devueltos por los listeners ejecutados.
     */
    public function dispatch(object $event): array;
}

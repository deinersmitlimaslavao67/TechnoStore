<?php

declare(strict_types=1);

namespace App\Domain\Event;

/**
 * Despachador síncrono en memoria para eventos de dominio y sus listeners.
 */
final class EventDispatcher implements EventDispatcherInterface
{
    /** @var array<string, list<callable>> */
    private array $listeners = [];

    public function listen(string $eventClass, callable $listener): void
    {
        $this->listeners[$eventClass][] = $listener;
    }

    public function dispatch(object $event): array
    {
        $results = [];
        foreach ($this->listeners[$event::class] ?? [] as $listener) {
            $results[] = $listener($event);
        }

        return $results;
    }
}

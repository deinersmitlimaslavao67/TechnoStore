<?php

declare(strict_types=1);

namespace App\Services;

use App\Domain\Exception\ValidationException;

/**
 * Coordina el listado y restauración de entidades eliminadas sin switch/match por tipo.
 */
final class TrashService
{
    /** @var array<string, Restorable> */
    private array $handlers = [];

    /**
     * @param iterable<Restorable> $restorables
     */
    public function __construct(iterable $restorables = [])
    {
        foreach ($restorables as $restorable) {
            $this->register($restorable);
        }
    }

    public function register(Restorable $restorable): void
    {
        $this->handlers[$restorable->trashType()] = $restorable;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listDeleted(string $type): array
    {
        return $this->handlerFor($type)->listDeleted();
    }

    public function restore(string $type, int $id): void
    {
        $this->handlerFor($type)->restore($id);
    }

    private function handlerFor(string $type): Restorable
    {
        $key = trim($type);
        if (!isset($this->handlers[$key])) {
            throw new ValidationException('Tipo no válido');
        }

        return $this->handlers[$key];
    }
}

<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Contrato para recursos administrables con papelera lógica (listar eliminados y restaurar).
 */
interface Restorable
{
    public function trashType(): string;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listDeleted(): array;

    public function restore(int $id): void;
}

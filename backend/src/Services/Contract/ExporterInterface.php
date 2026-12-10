<?php

declare(strict_types=1);

namespace App\Services\Contract;

/**
 * Contrato de exportación de hojas tabulares a un formato binario descargable.
 */
interface ExporterInterface
{
    /**
     * @param array<int, array{0: string, 1: string, 2: string}> $columns
     * @param array<int, array<string, mixed>> $rows
     * @param string[] $sumFields
     */
    public function addSheet(string $name, array $columns, array $rows, array $sumFields = []): self;

    public function exportBinary(): string;

    public function contentType(): string;

    public function reset(): self;
}

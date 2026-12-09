<?php

declare(strict_types=1);

namespace App\Report;

use App\Services\ExporterInterface;

/**
 * Estrategia para la generación de un reporte administrativo.
 */
interface ReportInterface
{
    public function key(): string;

    public function baseFilename(): string;

    public function populate(ExporterInterface $exporter): void;
}

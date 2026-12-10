<?php

declare(strict_types=1);

namespace App\Services;

use App\Services\Contract\ExporterInterface;

use App\Report\ReportRegistry;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Servicio orquestador de reportes administrativos mediante Strategy + ExporterInterface.
 */
class ReportService
{
    public function __construct(
        private ReportRegistry $registry,
        private ExporterInterface $exporter
    ) {
    }

    /**
     * @return array{binary: string, contentType: string, filename: string}
     */
    public function buildReport(string $type): array
    {
        $report = $this->registry->get($type);

        $this->exporter->reset();
        $report->populate($this->exporter);

        $today = (new DateTimeImmutable('now', new DateTimeZone('America/Bogota')))->format('Y-m-d');

        return [
            'binary'      => $this->exporter->exportBinary(),
            'contentType' => $this->exporter->contentType(),
            'filename'    => $report->baseFilename() . '_' . $today . '.xlsx',
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Report;

use InvalidArgumentException;

/**
 * Registro de estrategias de reportes disponibles indexado por tipo.
 */
class ReportRegistry
{
    /** @var array<string, ReportInterface> */
    private array $reports = [];

    /**
     * @param ReportInterface[] $reports
     */
    public function __construct(array $reports = [])
    {
        foreach ($reports as $report) {
            $this->register($report);
        }
    }

    public function register(ReportInterface $report): self
    {
        $this->reports[$report->key()] = $report;

        return $this;
    }

    public function has(string $type): bool
    {
        return isset($this->reports[$type]);
    }

    public function get(string $type): ReportInterface
    {
        if (!isset($this->reports[$type])) {
            throw new InvalidArgumentException('Tipo de reporte no válido', 400);
        }

        return $this->reports[$type];
    }

    /**
     * @return array<string, ReportInterface>
     */
    public function all(): array
    {
        return $this->reports;
    }
}

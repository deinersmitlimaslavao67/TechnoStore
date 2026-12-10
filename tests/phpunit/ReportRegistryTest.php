<?php

declare(strict_types=1);

namespace Tests;

use App\Report\ReportInterface;
use App\Report\ReportRegistry;
use App\Services\Contract\ExporterInterface;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ReportRegistryTest extends TestCase
{
    public function testRegistryResolvesRegisteredStrategyAndRejectsUnknown(): void
    {
        $fakeReport = new class () implements ReportInterface {
            public function key(): string { return 'demo_report'; }
            public function baseFilename(): string { return 'demo_report'; }
            public function populate(ExporterInterface $exporter): void {}
        };

        $registry = new ReportRegistry([$fakeReport]);
        self::assertTrue($registry->has('demo_report'));
        self::assertSame($fakeReport, $registry->get('demo_report'));
        self::assertCount(1, $registry->all());

        $this->expectException(InvalidArgumentException::class);
        $registry->get('non_existent');
    }
}

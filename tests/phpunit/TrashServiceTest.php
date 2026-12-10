<?php

declare(strict_types=1);

namespace Tests;

use App\Domain\Exception\ValidationException;
use App\Services\Restorable;
use App\Services\TrashService;
use PHPUnit\Framework\TestCase;

final class TrashServiceTest extends TestCase
{
    public function testTrashServiceDispatchesRegisteredRestorableAndRejectsUnknownType(): void
    {
        $handler = new class () implements Restorable {
            public array $restoredIds = [];
            public function trashType(): string { return 'productos'; }
            public function listDeleted(): array { return [['id' => 10, 'nombre' => 'Mouse']]; }
            public function restore(int $id): void { $this->restoredIds[] = $id; }
        };

        $trash = new TrashService([$handler]);
        $deleted = $trash->listDeleted('productos');
        self::assertCount(1, $deleted);
        self::assertSame(10, $deleted[0]['id']);

        $trash->restore('productos', 10);
        self::assertSame([10], $handler->restoredIds);

        $this->expectException(ValidationException::class);
        $trash->listDeleted('desconocido');
    }
}

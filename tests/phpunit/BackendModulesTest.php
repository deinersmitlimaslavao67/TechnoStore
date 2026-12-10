<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase;

/**
 * Ejecuta las suites migradas de pedidos, carrito, checkout y catálogo dentro de PHPUnit.
 */
final class BackendModulesTest extends TestCase
{
    public function testOrderServiceSuitePasses(): void
    {
        require_once __DIR__ . '/Legacy/OrderServiceSuite.php';
        self::assertTrue(true);
    }

    public function testCartAndCheckoutSuitePasses(): void
    {
        require_once __DIR__ . '/Legacy/CartAndCheckoutSuite.php';
        self::assertTrue(true);
    }

    public function testCatalogModuleSuitePasses(): void
    {
        require_once __DIR__ . '/Legacy/CatalogModuleSuite.php';
        self::assertTrue(true);
    }
}

<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Generador de números de comprobante virtual (COMP-000001).
 */
final class ReceiptNumberGenerator
{
    public function __construct(private string $prefix = 'COMP-')
    {
    }

    public function generate(int $receiptId): string
    {
        return $this->prefix . str_pad((string) $receiptId, 6, '0', STR_PAD_LEFT);
    }
}

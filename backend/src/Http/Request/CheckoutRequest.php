<?php

declare(strict_types=1);

namespace App\Http\Request;

use App\Domain\Enum\PaymentMethod;
use App\Domain\Exception\ValidationException;
use App\Domain\ValueObject\Address;
use InvalidArgumentException;

/**
 * Request DTO validado para confirmar un pedido (dirección de envío y método de pago).
 */
final class CheckoutRequest
{
    public function __construct(
        public readonly Address $shippingAddress,
        public readonly PaymentMethod $paymentMethod
    ) {
    }

    public static function fromArray(array $input): self
    {
        try {
            $shippingAddress = Address::forShipping(
                (string) ($input['pais_envio'] ?? ''),
                (string) ($input['ciudad_envio'] ?? ''),
                (string) ($input['barrio_envio'] ?? ''),
                (string) ($input['direccion_envio'] ?? '')
            );
        } catch (InvalidArgumentException $e) {
            throw new ValidationException($e->getMessage(), 0, $e);
        }

        $paymentMethod = PaymentMethod::tryFrom(trim((string) ($input['metodo_pago'] ?? '')));
        if ($paymentMethod === null) {
            throw new ValidationException('Elige un método de pago');
        }

        return new self(
            shippingAddress: $shippingAddress,
            paymentMethod: $paymentMethod
        );
    }
}

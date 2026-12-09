<?php

declare(strict_types=1);

namespace App\Domain\ValueObject;

use InvalidArgumentException;

/**
 * Value Object inmutable para direcciones de usuario y envío.
 */
final class Address
{
    public readonly string $country;
    public readonly string $city;
    public readonly string $neighborhood;
    public readonly string $street;

    public function __construct(
        string $country = '',
        string $city = '',
        string $neighborhood = '',
        string $street = ''
    ) {
        $country = trim($country);
        $city = trim($city);
        $neighborhood = trim($neighborhood);
        $street = trim($street);

        foreach ([$country, $city, $neighborhood] as $part) {
            if (mb_strlen($part) > 100) {
                throw new InvalidArgumentException('País, ciudad o barrio demasiado largos', 400);
            }
        }
        if (mb_strlen($street) > 255) {
            throw new InvalidArgumentException('La dirección de envío es demasiado larga', 400);
        }

        $this->country = $country;
        $this->city = $city;
        $this->neighborhood = $neighborhood;
        $this->street = $street;
    }

    public static function forShipping(
        string $country,
        string $city,
        string $neighborhood,
        string $street
    ): self {
        $address = new self($country, $city, $neighborhood, $street);

        if (mb_strlen($address->street) < 6) {
            throw new InvalidArgumentException('Escribe una dirección de envío válida', 400);
        }
        if ($address->country === '' || $address->city === '' || $address->neighborhood === '') {
            throw new InvalidArgumentException('Completa país, ciudad y barrio', 400);
        }

        return $address;
    }

    public static function fromNullable(
        ?string $country,
        ?string $city,
        ?string $neighborhood,
        ?string $street
    ): self {
        return new self(
            (string) ($country ?? ''),
            (string) ($city ?? ''),
            (string) ($neighborhood ?? ''),
            (string) ($street ?? '')
        );
    }

    public function formatted(): string
    {
        return implode(', ', array_filter([
            $this->street,
            $this->neighborhood,
            $this->city,
            $this->country,
        ]));
    }

    /**
     * @return array{pais: string, ciudad: string, barrio: string, direccion: string}
     */
    public function toArray(): array
    {
        return [
            'pais'      => $this->country,
            'ciudad'    => $this->city,
            'barrio'    => $this->neighborhood,
            'direccion' => $this->street,
        ];
    }
}

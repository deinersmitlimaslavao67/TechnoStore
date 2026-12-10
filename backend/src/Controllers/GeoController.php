<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Services\Contract\GeoProviderInterface;

/**
 * Controlador para consultas geográficas de países y ciudades.
 */
class GeoController
{
    public function __construct(private GeoProviderInterface $geo)
    {
    }

    public function countries(Request $request): void
    {
        Response::json(['data' => $this->geo->getCountries()]);
    }

    public function cities(Request $request): void
    {
        Response::json([
            'data' => $this->geo->getCities(
                $request->input('pais'),
                $request->input('q')
            ),
        ]);
    }
}

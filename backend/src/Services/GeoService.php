<?php

namespace App\Services;

use App\Core\Response;

/**
 * Servicio de consulta geográfica (países y ciudades) vía APIs externas.
 */
class GeoService
{
    public static function fetchJson(string $url, ?array $payload = null): array
    {
        $options = [
            'http' => [
                'method'        => $payload === null ? 'GET' : 'POST',
                'header'        => "Accept: application/json\r\nUser-Agent: TechnoStore/1.0\r\n"
                    . ($payload === null ? '' : "Content-Type: application/json\r\n"),
                'content'       => $payload === null ? '' : json_encode($payload, JSON_UNESCAPED_UNICODE),
                'timeout'       => 12,
                'ignore_errors' => true,
            ],
        ];
        $json = @file_get_contents($url, false, stream_context_create($options));
        $data = $json === false ? null : json_decode($json, true);
        return is_array($data) ? $data : [];
    }

    /**
     * @return string[]
     */
    public static function getCountries(): array
    {
        $data = self::fetchJson('https://restcountries.com/v3.1/all?fields=name');
        $countries = [];
        foreach ($data as $country) {
            $name = $country['name']['common'] ?? '';
            if ($name !== '') {
                $countries[] = $name;
            }
        }
        sort($countries, SORT_NATURAL | SORT_FLAG_CASE);
        return array_values(array_unique($countries));
    }

    /**
     * @return string[]
     */
    public static function getCities(string $pais, string $query): array
    {
        if ($pais === '') {
            Response::error('Selecciona un país');
        }
        if ($query === '') {
            return [];
        }

        $search = rawurlencode($query . ', ' . $pais);
        $data   = self::fetchJson("https://nominatim.openstreetmap.org/search?format=jsonv2&limit=12&addressdetails=1&featuretype=city&q=$search");
        $cities = [];
        foreach ($data as $place) {
            $address = $place['address'] ?? [];
            $city    = $address['city'] ?? $address['town'] ?? $address['municipality'] ?? $address['village'] ?? '';
            if ($city !== '' && stripos($place['display_name'] ?? '', $pais) !== false) {
                $cities[] = $city;
            }
        }
        sort($cities, SORT_NATURAL | SORT_FLAG_CASE);
        return $cities;
    }
}

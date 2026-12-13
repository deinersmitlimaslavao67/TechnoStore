<?php

declare(strict_types=1);

namespace App\Infrastructure\Geo;

use App\Services\Contract\GeoProviderInterface;

use InvalidArgumentException;

/**
 * Proveedor geográfico vía RestCountries y Nominatim con caché en memoria/disco y timeout corto.
 */
class NominatimGeoProvider implements GeoProviderInterface
{
    /** @var array<string, array{expires: int, data: array}> */
    private array $memoryCache = [];

    private string $cacheDir;

    public function __construct(
        private int $timeoutSeconds = 4,
        private int $cacheTtlSeconds = 300,
        ?string $cacheDir = null
    ) {
        $this->cacheDir = $cacheDir ?? (sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'technostore_geo_cache');
    }

    /**
     * @return string[]
     */
    public function getCountries(): array
    {
        $cached = $this->getCached('countries');
        if ($cached !== null) {
            return $cached;
        }

        $data = $this->fetchJson('https://restcountries.com/v3.1/all?fields=name');
        $countries = [];
        foreach ($data as $country) {
            $name = (string) ($country['name']['common'] ?? '');
            if ($name !== '') {
                $countries[] = $name;
            }
        }
        sort($countries, SORT_NATURAL | SORT_FLAG_CASE);
        $result = array_values(array_unique($countries));

        if ($result !== []) {
            $this->putCached('countries', $result);
        }

        return $result;
    }

    /**
     * @return string[]
     */
    public function getCities(string $country, string $query): array
    {
        $country = trim($country);
        $query = trim($query);
        if ($country === '') {
            throw new InvalidArgumentException('Selecciona un país', 400);
        }
        if ($query === '') {
            return [];
        }

        $cacheKey = 'cities_' . sha1(mb_strtolower($country) . '|' . mb_strtolower($query));
        $cached = $this->getCached($cacheKey);
        if ($cached !== null) {
            return $cached;
        }

        $search = rawurlencode($query . ', ' . $country);
        $data = $this->fetchJson(
            "https://nominatim.openstreetmap.org/search?format=jsonv2&limit=12&addressdetails=1&featuretype=city&q=$search"
        );
        $cities = [];
        foreach ($data as $place) {
            $address = $place['address'] ?? [];
            $city = (string) ($address['city'] ?? $address['town'] ?? $address['municipality'] ?? $address['village'] ?? '');
            if ($city !== '' && stripos((string) ($place['display_name'] ?? ''), $country) !== false) {
                $cities[] = $city;
            }
        }
        sort($cities, SORT_NATURAL | SORT_FLAG_CASE);
        $result = array_values(array_unique($cities));

        if ($result !== []) {
            $this->putCached($cacheKey, $result);
        }

        return $result;
    }

    protected function fetchJson(string $url): array
    {
        $options = [
            'http' => [
                'method'        => 'GET',
                'header'        => "Accept: application/json\r\nUser-Agent: TechnoStore/1.0\r\n",
                'timeout'       => max(1, $this->timeoutSeconds),
                'ignore_errors' => true,
            ],
        ];
        $json = @file_get_contents($url, false, stream_context_create($options));
        $data = $json === false ? null : json_decode($json, true);

        return is_array($data) ? $data : [];
    }

    private function getCached(string $key): ?array
    {
        $now = time();
        if (isset($this->memoryCache[$key])) {
            if ($this->memoryCache[$key]['expires'] >= $now) {
                return $this->memoryCache[$key]['data'];
            }
            unset($this->memoryCache[$key]);
        }

        $file = $this->cacheDir . DIRECTORY_SEPARATOR . $key . '.json';
        if (!is_file($file)) {
            return null;
        }

        $raw = @file_get_contents($file);
        if ($raw === false) {
            return null;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || !isset($decoded['expires'], $decoded['data']) || !is_int($decoded['expires']) || !is_array($decoded['data']) || $decoded['expires'] < $now) {
            @unlink($file);
            return null;
        }

        $entry = [
            'expires' => $decoded['expires'],
            'data'    => $decoded['data'],
        ];
        $this->memoryCache[$key] = $entry;

        return $entry['data'];
    }

    private function putCached(string $key, array $data): void
    {
        $entry = [
            'expires' => time() + max(1, $this->cacheTtlSeconds),
            'data'    => $data,
        ];
        $this->memoryCache[$key] = $entry;

        if (!is_dir($this->cacheDir)) {
            @mkdir($this->cacheDir, 0755, true);
        }
        $file = $this->cacheDir . DIRECTORY_SEPARATOR . $key . '.json';
        @file_put_contents($file, json_encode($entry, JSON_UNESCAPED_UNICODE));
    }
}

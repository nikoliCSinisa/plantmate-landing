<?php

namespace App\Services\Weather;

use Illuminate\Support\Facades\Http;

class OpenMeteoWeatherProvider implements WeatherProviderInterface
{
    public function __construct(
        private readonly array $config = [],
    ) {
    }

    public function resolveLocation(string $query): ?array
    {
        $response = Http::baseUrl($this->geocodingBaseUrl())
            ->timeout(10)
            ->acceptJson()
            ->get('/v1/search', [
                'name' => $query,
                'count' => 1,
                'language' => 'sr',
                'format' => 'json',
            ]);

        if (!$response->successful()) {
            return null;
        }

        $results = $response->json('results');

        if (!is_array($results) || empty($results[0])) {
            return null;
        }

        return $results[0];
    }

    public function getWeather(float $latitude, float $longitude): ?array
    {
        $response = Http::baseUrl($this->forecastBaseUrl())
            ->timeout(10)
            ->acceptJson()
            ->get('/v1/forecast', [
                'latitude' => $latitude,
                'longitude' => $longitude,
                'current' => 'temperature_2m,weather_code,wind_speed_10m,wind_direction_10m,precipitation',
                'temperature_unit' => 'celsius',
                'wind_speed_unit' => 'kmh',
                'precipitation_unit' => 'mm',
                'timezone' => 'auto',
                'forecast_days' => 1,
            ]);

        if (!$response->successful()) {
            return null;
        }

        $payload = $response->json();

        return is_array($payload) ? $payload : null;
    }

    private function forecastBaseUrl(): string
    {
        return rtrim((string) ($this->config['forecast_base_url'] ?? 'https://api.open-meteo.com'), '/');
    }

    private function geocodingBaseUrl(): string
    {
        return rtrim((string) ($this->config['geocoding_base_url'] ?? 'https://geocoding-api.open-meteo.com'), '/');
    }
}

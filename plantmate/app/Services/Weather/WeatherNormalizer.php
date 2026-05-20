<?php

namespace App\Services\Weather;

class WeatherNormalizer
{
    public function normalizeLocation(string $provider, array $payload): ?array
    {
        return match ($provider) {
            'open_meteo' => $this->normalizeOpenMeteoLocation($payload),
            default => null,
        };
    }

    public function normalizeWeather(string $provider, array $payload): ?array
    {
        return match ($provider) {
            'open_meteo' => $this->normalizeOpenMeteoWeather($payload),
            default => null,
        };
    }

    private function normalizeOpenMeteoLocation(array $payload): ?array
    {
        if (!isset($payload['latitude'], $payload['longitude'])) {
            return null;
        }

        $parts = array_filter([
            $payload['name'] ?? null,
            $payload['admin1'] ?? null,
            $payload['country'] ?? null,
        ]);

        return [
            'latitude' => (float) $payload['latitude'],
            'longitude' => (float) $payload['longitude'],
            'weather_location_label' => $parts ? implode(', ', $parts) : null,
        ];
    }

    private function normalizeOpenMeteoWeather(array $payload): ?array
    {
        $current = $payload['current'] ?? null;

        if (!is_array($current)) {
            return null;
        }

        $windSpeed = $this->toNullableFloat($current['wind_speed_10m'] ?? null);
        $windDirection = $this->toNullableFloat($current['wind_direction_10m'] ?? null);
        $precipitation = $this->toNullableFloat($current['precipitation'] ?? null);
        $weatherCode = isset($current['weather_code']) ? (int) $current['weather_code'] : null;

        return [
            'temperature' => $this->toNullableFloat($current['temperature_2m'] ?? null),
            'condition' => $this->mapWeatherCodeToLabel($weatherCode),
            'weather_code' => $weatherCode,
            'wind_speed' => $windSpeed,
            'wind_direction' => $windDirection,
            'wind_direction_label' => $this->mapWindDirection($windDirection),
            'precipitation' => $precipitation,
            'precipitation_hint' => $this->getPrecipitationHint($precipitation),
            'observed_at' => $current['time'] ?? null,
        ];
    }

    private function mapWeatherCodeToLabel(?int $code): string
    {
        return match ($code) {
            0 => 'Vedro',
            1, 2 => 'Delimično oblačno',
            3 => 'Oblačno',
            45, 48 => 'Magla',
            51, 53, 55, 56, 57 => 'Rosulja',
            61, 63, 65, 66, 67 => 'Kiša',
            71, 73, 75, 77 => 'Sneg',
            80, 81, 82 => 'Pljuskovi',
            85, 86 => 'Snežni pljuskovi',
            95, 96, 99 => 'Olujno',
            default => 'Umereno vreme',
        };
    }

    private function getPrecipitationHint(?float $precipitation): ?string
    {
        if ($precipitation === null) {
            return null;
        }

        if ($precipitation <= 0) {
            return 'Bez kiše';
        }

        if ($precipitation < 1) {
            return 'Moguća slaba kiša';
        }

        return 'Kiša je moguća';
    }

    private function mapWindDirection(?float $degrees): ?string
    {
        if ($degrees === null) {
            return null;
        }

        $directions = ['S', 'SI', 'I', 'JI', 'J', 'JZ', 'Z', 'SZ'];
        $index = (int) round($degrees / 45) % 8;

        return $directions[$index] ?? null;
    }

    private function toNullableFloat(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }
}

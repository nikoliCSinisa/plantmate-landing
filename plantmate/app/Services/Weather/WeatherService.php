<?php

namespace App\Services\Weather;

use App\Models\Garden;
use Illuminate\Support\Facades\Log;

class WeatherService
{
    public function __construct(
        private readonly WeatherProviderInterface $provider,
        private readonly WeatherNormalizer $normalizer,
    ) {
    }

    public function getGardenWeather(Garden $garden): array
    {
        [$latitude, $longitude, $locationLabel] = $this->resolveGardenCoordinates($garden);

        if ($latitude === null || $longitude === null) {
            return [
                'status' => 'placeholder',
                'location_label' => $garden->weather_location_label ?: $garden->location,
                'message' => 'Dodaj precizniju lokaciju bašte za lokalnu prognozu.',
            ];
        }

        try {
            $payload = $this->provider->getWeather($latitude, $longitude);

            if (!$payload) {
                return [
                    'status' => 'placeholder',
                    'location_label' => $locationLabel,
                    'message' => 'Vremenski podaci će uskoro biti dostupni za ovu baštu.',
                ];
            }

            $providerName = $this->getProviderName();
            $normalized = $this->normalizer->normalizeWeather($providerName, $payload);

            if (!$normalized) {
                return [
                    'status' => 'placeholder',
                    'location_label' => $locationLabel,
                    'message' => 'Vremenski podaci trenutno nisu dostupni.',
                ];
            }

            $windThreshold = (float) config('weather-providers.high_wind_threshold_kmh', 25);
            $windSpeed = $normalized['wind_speed'] ?? null;

            return [
                'status' => 'ok',
                'provider' => $providerName,
                'location_label' => $locationLabel,
                'temperature' => $normalized['temperature'],
                'condition' => $normalized['condition'],
                'wind_speed' => $windSpeed,
                'wind_direction' => $normalized['wind_direction'],
                'wind_direction_label' => $normalized['wind_direction_label'],
                'precipitation' => $normalized['precipitation'],
                'precipitation_hint' => $normalized['precipitation_hint'],
                'observed_at' => $normalized['observed_at'],
                'advisory' => $windSpeed !== null && $windSpeed >= $windThreshold
                    ? 'Vetar je pojačan — izbegni prskanje i setvu sitnog semena.'
                    : null,
            ];
        } catch (\Throwable $exception) {
            Log::warning('Weather provider lookup failed.', [
                'garden_id' => $garden->id,
                'provider' => $this->getProviderName(),
                'message' => $exception->getMessage(),
            ]);

            return [
                'status' => 'placeholder',
                'location_label' => $locationLabel,
                'message' => 'Vremenski podaci trenutno nisu dostupni.',
            ];
        }
    }

    private function resolveGardenCoordinates(Garden $garden): array
    {
        if ($garden->latitude !== null && $garden->longitude !== null) {
            return [
                (float) $garden->latitude,
                (float) $garden->longitude,
                $garden->weather_location_label ?: $garden->location,
            ];
        }

        $locationQuery = trim((string) ($garden->location ?? ''));

        if ($locationQuery === '') {
            return [null, null, $garden->weather_location_label];
        }

        try {
            $locationPayload = $this->provider->resolveLocation($locationQuery);

            if (!$locationPayload) {
                return [null, null, $garden->weather_location_label ?: $garden->location];
            }

            $normalizedLocation = $this->normalizer->normalizeLocation(
                $this->getProviderName(),
                $locationPayload,
            );

            if (!$normalizedLocation) {
                return [null, null, $garden->weather_location_label ?: $garden->location];
            }

            $garden->forceFill([
                'latitude' => $normalizedLocation['latitude'],
                'longitude' => $normalizedLocation['longitude'],
                'weather_location_label' => $normalizedLocation['weather_location_label'],
            ])->save();

            return [
                $normalizedLocation['latitude'],
                $normalizedLocation['longitude'],
                $normalizedLocation['weather_location_label'] ?: $garden->location,
            ];
        } catch (\Throwable $exception) {
            Log::warning('Weather geocoding failed.', [
                'garden_id' => $garden->id,
                'location' => $garden->location,
                'provider' => $this->getProviderName(),
                'message' => $exception->getMessage(),
            ]);

            return [null, null, $garden->weather_location_label ?: $garden->location];
        }
    }

    private function getProviderName(): string
    {
        return match ($this->provider::class) {
            OpenMeteoWeatherProvider::class => 'open_meteo',
            default => config('weather-providers.default_provider', 'open_meteo'),
        };
    }
}

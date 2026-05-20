<?php

namespace App\Services\Weather;

interface WeatherProviderInterface
{
    public function resolveLocation(string $query): ?array;

    public function getWeather(float $latitude, float $longitude): ?array;
}

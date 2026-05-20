<?php

return [
    'default_provider' => env('WEATHER_PROVIDER', 'open_meteo'),

    'providers' => [
        'open_meteo' => [
            'driver' => 'open_meteo',
            'forecast_base_url' => env('OPEN_METEO_FORECAST_BASE_URL', 'https://api.open-meteo.com'),
            'geocoding_base_url' => env('OPEN_METEO_GEOCODING_BASE_URL', 'https://geocoding-api.open-meteo.com'),
        ],
    ],

    'high_wind_threshold_kmh' => env('WEATHER_HIGH_WIND_THRESHOLD_KMH', 25),
];

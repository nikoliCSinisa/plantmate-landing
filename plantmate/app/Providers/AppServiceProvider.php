<?php

namespace App\Providers;

use App\Services\Plants\MockPlantProvider;
use App\Services\Plants\PlantProviderInterface;
use App\Services\Plants\PerenualPlantProvider;
use App\Services\Weather\OpenMeteoWeatherProvider;
use App\Services\Weather\WeatherProviderInterface;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(PlantProviderInterface::class, function () {
            $providerName = config('plant-providers.default_provider', 'mock');
            $providerConfig = config("plant-providers.providers.{$providerName}", []);

            return match ($providerName) {
                'perenual' => new PerenualPlantProvider($providerConfig),
                'mock' => new MockPlantProvider($providerConfig),
                default => new MockPlantProvider($providerConfig),
            };
        });

        $this->app->singleton(WeatherProviderInterface::class, function () {
            $providerName = config('weather-providers.default_provider', 'open_meteo');
            $providerConfig = config("weather-providers.providers.{$providerName}", []);

            return match ($providerName) {
                'open_meteo' => new OpenMeteoWeatherProvider($providerConfig),
                default => new OpenMeteoWeatherProvider($providerConfig),
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}

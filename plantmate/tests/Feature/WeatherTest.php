<?php

namespace Tests\Feature;

use App\Models\Garden;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WeatherTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_returns_weather_using_existing_garden_coordinates(): void
    {
        $garden = Garden::create([
            'name' => 'Test bašta',
            'garden_type' => 'classic',
            'location' => 'Novi Sad',
            'latitude' => 45.2671,
            'longitude' => 19.8335,
        ]);

        Http::fake([
            'https://api.open-meteo.com/v1/forecast*' => Http::response([
                'current' => [
                    'time' => '2026-05-20T10:00',
                    'temperature_2m' => 24.2,
                    'weather_code' => 1,
                    'wind_speed_10m' => 12.4,
                    'wind_direction_10m' => 180,
                    'precipitation' => 0,
                ],
            ]),
        ]);

        $response = $this->getJson("/api/weather?garden_id={$garden->id}");

        $response
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('condition', 'Delimično oblačno')
            ->assertJsonPath('precipitation_hint', 'Bez kiše');
    }

    public function test_it_geocodes_garden_location_and_saves_coordinates(): void
    {
        $garden = Garden::create([
            'name' => 'Test bašta',
            'garden_type' => 'classic',
            'location' => 'Subotica',
        ]);

        Http::fake([
            'https://geocoding-api.open-meteo.com/v1/search*' => Http::response([
                'results' => [
                    [
                        'name' => 'Subotica',
                        'latitude' => 46.1,
                        'longitude' => 19.66,
                        'country' => 'Srbija',
                        'admin1' => 'Vojvodina',
                    ],
                ],
            ]),
            'https://api.open-meteo.com/v1/forecast*' => Http::response([
                'current' => [
                    'time' => '2026-05-20T10:00',
                    'temperature_2m' => 28.1,
                    'weather_code' => 3,
                    'wind_speed_10m' => 29,
                    'wind_direction_10m' => 225,
                    'precipitation' => 0.4,
                ],
            ]),
        ]);

        $response = $this->getJson("/api/weather?garden_id={$garden->id}");

        $response
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('location_label', 'Subotica, Vojvodina, Srbija')
            ->assertJsonPath('advisory', 'Vetar je pojačan — izbegni prskanje i setvu sitnog semena.');

        $this->assertDatabaseHas('gardens', [
            'id' => $garden->id,
            'weather_location_label' => 'Subotica, Vojvodina, Srbija',
        ]);
    }
}

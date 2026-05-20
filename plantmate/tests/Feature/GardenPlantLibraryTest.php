<?php

namespace Tests\Feature;

use App\Models\Garden;
use App\Models\Plant;
use App\Services\Plants\MockPlantProvider;
use App\Services\Plants\PlantProviderInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GardenPlantLibraryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('plant-providers.default_provider', 'mock');
        $this->app->bind(PlantProviderInterface::class, function () {
            return new MockPlantProvider(config('plant-providers.providers.mock', []));
        });
    }

    public function test_it_reuses_an_existing_plant_by_normalized_name(): void
    {
        $garden = Garden::create([
            'name' => 'Moja bašta',
            'garden_type' => 'classic',
        ]);

        $plant = Plant::create([
            'name' => 'Paradajz',
        ]);

        $response = $this->postJson('/api/garden-plant-library', [
            'garden_id' => $garden->id,
            'plant_name' => '  paradajz  ',
            'latin_name' => 'Solanum lycopersicum',
            'category' => 'Povrće',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('plant_id', $plant->id)
            ->assertJsonPath('plant.id', $plant->id)
            ->assertJsonPath('plant.result_source', 'local');

        $this->assertDatabaseCount('plants', 1);
        $this->assertDatabaseHas('garden_plant_library', [
            'garden_id' => $garden->id,
            'plant_id' => $plant->id,
        ]);
    }

    public function test_it_prevents_duplicate_library_entries_in_the_same_garden(): void
    {
        $garden = Garden::create([
            'name' => 'Moja bašta',
            'garden_type' => 'classic',
        ]);

        $plant = Plant::create([
            'name' => 'Bosiljak',
        ]);

        $firstResponse = $this->postJson('/api/garden-plant-library', [
            'garden_id' => $garden->id,
            'plant_id' => $plant->id,
        ]);

        $secondResponse = $this->postJson('/api/garden-plant-library', [
            'garden_id' => $garden->id,
            'plant_id' => $plant->id,
            'notes' => 'Koristan uz paradajz.',
        ]);

        $firstResponse->assertCreated();
        $secondResponse
            ->assertOk()
            ->assertJsonPath('plant.result_source', 'local');

        $this->assertDatabaseCount('garden_plant_library', 1);
        $this->assertDatabaseHas('garden_plant_library', [
            'garden_id' => $garden->id,
            'plant_id' => $plant->id,
            'notes' => 'Koristan uz paradajz.',
        ]);
    }

    public function test_it_imports_from_provider_when_adding_a_missing_plant_to_library(): void
    {
        $garden = Garden::create([
            'name' => 'Moja bašta',
            'garden_type' => 'classic',
        ]);

        $response = $this->postJson('/api/garden-plant-library', [
            'garden_id' => $garden->id,
            'plant_name' => 'Ruzmarin',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('plant.name', 'Ruzmarin')
            ->assertJsonPath('plant.source', 'mock')
            ->assertJsonPath('plant.result_source', 'provider');

        $this->assertDatabaseHas('plants', [
            'name' => 'Ruzmarin',
            'source' => 'mock',
        ]);
    }
}

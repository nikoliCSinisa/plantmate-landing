<?php

namespace Tests\Feature;

use App\Models\Garden;
use App\Models\GrowingArea;
use App\Models\Plant;
use App\Models\Planting;
use App\Models\Season;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlantingGardenValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_a_planting_when_area_and_season_belong_to_the_same_garden(): void
    {
        [$gardenOne, $areaOne, $seasonOne] = $this->createGardenAreaAndSeason('Prva bašta');
        $plant = Plant::create(['name' => 'Paradajz']);

        $response = $this->postJson('/api/plantings', [
            'growing_area_id' => $areaOne->id,
            'plant_id' => $plant->id,
            'season_id' => $seasonOne->id,
            'status' => 'active',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('growing_area_id', $areaOne->id)
            ->assertJsonPath('season_id', $seasonOne->id);

        $this->assertDatabaseHas('plantings', [
            'growing_area_id' => $areaOne->id,
            'plant_id' => $plant->id,
            'season_id' => $seasonOne->id,
        ]);
    }

    public function test_it_rejects_a_planting_when_the_season_belongs_to_another_garden(): void
    {
        [, $areaOne] = $this->createGardenAreaAndSeason('Prva bašta');
        [, , $seasonTwo] = $this->createGardenAreaAndSeason('Druga bašta');
        $plant = Plant::create(['name' => 'Paprika']);

        $response = $this->postJson('/api/plantings', [
            'growing_area_id' => $areaOne->id,
            'plant_id' => $plant->id,
            'season_id' => $seasonTwo->id,
            'status' => 'active',
        ]);

        $response
            ->assertStatus(422)
            ->assertJsonValidationErrors(['season_id']);

        $this->assertDatabaseCount('plantings', 0);
    }

    public function test_it_rejects_updating_a_planting_to_use_a_season_from_another_garden(): void
    {
        [$gardenOne, $areaOne, $seasonOne] = $this->createGardenAreaAndSeason('Prva bašta');
        [, , $seasonTwo] = $this->createGardenAreaAndSeason('Druga bašta');
        $plant = Plant::create(['name' => 'Krastavac']);
        $planting = Planting::create([
            'growing_area_id' => $areaOne->id,
            'plant_id' => $plant->id,
            'season_id' => $seasonOne->id,
            'status' => 'active',
        ]);

        $response = $this->patchJson("/api/plantings/{$planting->id}", [
            'season_id' => $seasonTwo->id,
        ]);

        $response
            ->assertStatus(422)
            ->assertJsonValidationErrors(['season_id']);

        $this->assertDatabaseHas('plantings', [
            'id' => $planting->id,
            'season_id' => $seasonOne->id,
        ]);
    }

    public function test_it_filters_plantings_by_garden_id(): void
    {
        [$gardenOne, $areaOne, $seasonOne] = $this->createGardenAreaAndSeason('Prva bašta');
        [$gardenTwo, $areaTwo, $seasonTwo] = $this->createGardenAreaAndSeason('Druga bašta');
        $plantOne = Plant::create(['name' => 'Paradajz']);
        $plantTwo = Plant::create(['name' => 'Paprika']);
        $plantingOne = Planting::create([
            'growing_area_id' => $areaOne->id,
            'plant_id' => $plantOne->id,
            'season_id' => $seasonOne->id,
            'status' => 'active',
        ]);
        Planting::create([
            'growing_area_id' => $areaTwo->id,
            'plant_id' => $plantTwo->id,
            'season_id' => $seasonTwo->id,
            'status' => 'active',
        ]);

        $response = $this->getJson("/api/plantings?garden_id={$gardenOne->id}");

        $response
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $plantingOne->id)
            ->assertJsonPath('0.growing_area.garden_id', $gardenOne->id);

        $this->assertNotEquals($gardenOne->id, $gardenTwo->id);
    }

    private function createGardenAreaAndSeason(string $gardenName): array
    {
        $garden = Garden::create([
            'name' => $gardenName,
            'garden_type' => 'classic',
        ]);

        $area = GrowingArea::create([
            'garden_id' => $garden->id,
            'name' => "{$gardenName} zona",
            'type' => 'field',
        ]);

        $season = Season::create([
            'garden_id' => $garden->id,
            'name' => "{$gardenName} sezona",
            'status' => 'active',
        ]);

        return [$garden, $area, $season];
    }
}

<?php

namespace Tests\Feature;

use App\Models\Garden;
use App\Models\GrowingArea;
use App\Models\Plant;
use App\Models\Planting;
use App\Models\Season;
use App\Services\GardenAwarenessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GardenAwarenessServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_returns_combined_awareness_reasons_for_rotation_companion_and_proximity(): void
    {
        $garden = Garden::create([
            'name' => 'Awareness basta',
            'garden_type' => 'classic',
        ]);

        $oldSeason = Season::create([
            'garden_id' => $garden->id,
            'name' => '2025',
            'status' => 'archived',
        ]);

        $activeSeason = Season::create([
            'garden_id' => $garden->id,
            'name' => '2026',
            'status' => 'active',
        ]);

        $mainArea = GrowingArea::create([
            'garden_id' => $garden->id,
            'name' => 'Leja 1',
            'type' => 'bed',
            'position' => 1,
        ]);

        $neighborArea = GrowingArea::create([
            'garden_id' => $garden->id,
            'name' => 'Leja 2',
            'type' => 'bed',
            'position' => 2,
        ]);

        $tomato = Plant::create([
            'name' => 'Paradajz',
            'rotation_family' => 'Solanaceae',
            'companion_bad' => ['Krompir', 'Kupus'],
        ]);

        $potato = Plant::create([
            'name' => 'Krompir',
            'rotation_family' => 'Solanaceae',
            'companion_bad' => ['Paradajz'],
        ]);

        $cabbage = Plant::create([
            'name' => 'Kupus',
            'rotation_family' => 'Brassicaceae',
            'companion_bad' => ['Paradajz'],
        ]);

        $basil = Plant::create([
            'name' => 'Bosiljak',
            'rotation_family' => 'Lamiaceae',
            'companion_bad' => [],
        ]);

        $carrot = Plant::create([
            'name' => 'Sargarepa',
            'rotation_family' => 'Apiaceae',
            'companion_bad' => [],
        ]);

        Planting::create([
            'growing_area_id' => $mainArea->id,
            'plant_id' => $potato->id,
            'season_id' => $oldSeason->id,
            'planting_year' => 2025,
            'status' => 'harvested',
        ]);

        Planting::create([
            'growing_area_id' => $mainArea->id,
            'plant_id' => $cabbage->id,
            'season_id' => $activeSeason->id,
            'planting_year' => 2026,
            'status' => 'active',
        ]);

        Planting::create([
            'growing_area_id' => $neighborArea->id,
            'plant_id' => $potato->id,
            'season_id' => $activeSeason->id,
            'planting_year' => 2026,
            'status' => 'active',
        ]);

        $awareness = app(GardenAwarenessService::class)->evaluatePlanting(
            $garden->id,
            $mainArea->id,
            $tomato->id,
        );

        $this->assertSame('caution', $awareness['level']);
        $this->assertSame('Vredi proveriti raspored', $awareness['title']);
        $this->assertSame(['family', 'companion', 'proximity'], $awareness['reasons']);
        $this->assertStringContainsString('iste family grupe', $awareness['message']);
        $this->assertStringContainsString('istoj zoni', $awareness['message']);
        $this->assertStringContainsString('susednim zonama', $awareness['message']);
        $this->assertCount(2, $awareness['alternatives']);
        $this->assertSame(['Bosiljak', 'Sargarepa'], array_column($awareness['alternatives'], 'name'));
    }

    public function test_it_persists_awareness_snapshot_when_creating_a_planting(): void
    {
        $garden = Garden::create([
            'name' => 'Snapshot basta',
            'garden_type' => 'classic',
        ]);

        $season = Season::create([
            'garden_id' => $garden->id,
            'name' => '2026',
            'status' => 'active',
        ]);

        $area = GrowingArea::create([
            'garden_id' => $garden->id,
            'name' => 'Leja 1',
            'type' => 'bed',
            'position' => 1,
        ]);

        $tomato = Plant::create([
            'name' => 'Paradajz',
            'rotation_family' => 'Solanaceae',
            'companion_bad' => ['Kupus'],
        ]);

        $cabbage = Plant::create([
            'name' => 'Kupus',
            'rotation_family' => 'Brassicaceae',
            'companion_bad' => ['Paradajz'],
        ]);

        $basil = Plant::create([
            'name' => 'Bosiljak',
            'rotation_family' => 'Lamiaceae',
            'companion_bad' => [],
        ]);

        Planting::create([
            'growing_area_id' => $area->id,
            'plant_id' => $cabbage->id,
            'season_id' => $season->id,
            'planting_year' => 2026,
            'status' => 'active',
        ]);

        $response = $this->postJson('/api/plantings', [
            'growing_area_id' => $area->id,
            'plant_id' => $tomato->id,
            'season_id' => $season->id,
            'status' => 'active',
            'planting_year' => 2026,
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('awareness_snapshot.level', 'caution')
            ->assertJsonPath('awareness_snapshot.reasons.0', 'companion')
            ->assertJsonPath('awareness_snapshot.related_plants.0', 'Kupus');

        $planting = Planting::query()->where('plant_id', $tomato->id)->firstOrFail();

        $this->assertSame('Vredi proveriti raspored', $planting->awareness_snapshot['title']);
        $this->assertSame(['companion'], $planting->awareness_snapshot['reasons']);
        $this->assertSame('Kupus', $planting->awareness_snapshot['related_plants'][0]);
        $this->assertSame('Bosiljak', $planting->awareness_snapshot['alternatives'][0]['name']);
    }
}

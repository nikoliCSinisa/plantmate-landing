<?php

namespace Tests\Feature;

use App\Models\Garden;
use App\Models\GardenPlantLibrary;
use App\Models\GrowingArea;
use App\Models\Note;
use App\Models\Plant;
use App\Models\PlantSynonym;
use App\Models\Planting;
use App\Models\Season;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ResetPlantCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_command_clears_plant_links_and_seeds_clean_examples(): void
    {
        $garden = Garden::create([
            'name' => 'Test basta',
            'garden_type' => 'classic',
        ]);
        $area = GrowingArea::create([
            'garden_id' => $garden->id,
            'name' => 'Leja 1',
            'type' => 'bed',
        ]);
        $season = Season::create([
            'garden_id' => $garden->id,
            'name' => '2026',
            'status' => 'active',
        ]);
        $wrongPlant = Plant::create([
            'name' => 'Cyphomandra betacea',
            'latin_name' => 'Cyphomandra betacea',
            'source' => 'manual',
        ]);

        PlantSynonym::create([
            'plant_id' => $wrongPlant->id,
            'local_name' => 'paradajz',
            'search_name' => 'paradajz',
            'provider_search_name' => 'cyphomandra betacea',
            'display_name' => 'Paradajz',
            'language' => 'sr',
        ]);

        $planting = Planting::create([
            'growing_area_id' => $area->id,
            'plant_id' => $wrongPlant->id,
            'season_id' => $season->id,
            'planting_year' => 2026,
            'status' => 'active',
        ]);

        GardenPlantLibrary::create([
            'garden_id' => $garden->id,
            'plant_id' => $wrongPlant->id,
            'custom_name' => 'Paradajz',
        ]);

        $note = Note::create([
            'garden_id' => $garden->id,
            'growing_area_id' => $area->id,
            'planting_id' => $planting->id,
            'season_id' => $season->id,
            'title' => 'Planting note',
            'content' => 'Keep this note.',
        ]);

        $this->artisan('plantmate:reset-plant-catalog')
            ->expectsOutputToContain('Dev-only operation')
            ->expectsOutputToContain('Plant catalog reset complete.')
            ->assertExitCode(0);

        $this->assertDatabaseCount('plants', 20);
        $this->assertDatabaseCount('plant_synonyms', 24);
        $this->assertDatabaseCount('garden_plant_library', 0);
        $this->assertDatabaseCount('plantings', 0);

        $this->assertDatabaseHas('notes', [
            'id' => $note->id,
            'content' => 'Keep this note.',
            'planting_id' => null,
        ]);
        $this->assertDatabaseHas('gardens', ['id' => $garden->id]);
        $this->assertDatabaseHas('growing_areas', ['id' => $area->id]);
        $this->assertDatabaseHas('seasons', ['id' => $season->id]);

        $response = $this->getJson('/api/plants/search?q=Paradajz');

        $response
            ->assertOk()
            ->assertJsonPath('name', 'Solanum lycopersicum')
            ->assertJsonPath('latin_name', 'Solanum lycopersicum')
            ->assertJsonPath('matched_display_name', 'Paradajz')
            ->assertJsonPath('result_source', 'local');

        $this->getJson('/api/plants/search?q=Mrkva')
            ->assertOk()
            ->assertJsonPath('latin_name', 'Daucus carota')
            ->assertJsonPath('matched_display_name', 'Mrkva');

        $this->getJson('/api/plants/search?q=Boranija')
            ->assertOk()
            ->assertJsonPath('latin_name', 'Phaseolus vulgaris')
            ->assertJsonPath('matched_display_name', 'Boranija');

        $this->assertDatabaseHas('plant_synonyms', [
            'local_name' => 'mrkva',
            'display_name' => 'Mrkva',
            'alias_type' => 'regional_name',
            'source' => 'seed',
        ]);
        $this->assertDatabaseHas('plant_synonyms', [
            'local_name' => 'boranija',
            'display_name' => 'Boranija',
            'alias_type' => 'usage_name',
            'source' => 'seed',
        ]);

        $this->assertDatabaseMissing('plants', [
            'name' => 'Cyphomandra betacea',
        ]);
    }

    public function test_reset_command_can_clear_without_reseeding(): void
    {
        $plant = Plant::create([
            'name' => 'Messy plant',
            'source' => 'manual',
        ]);

        PlantSynonym::create([
            'plant_id' => $plant->id,
            'local_name' => 'messy',
            'search_name' => 'messy',
            'provider_search_name' => 'messy',
            'display_name' => 'Messy',
            'language' => 'sr',
        ]);

        $this->artisan('plantmate:reset-plant-catalog --no-seed')
            ->assertExitCode(0);

        $this->assertDatabaseCount('plants', 0);
        $this->assertDatabaseCount('plant_synonyms', 0);
    }

    public function test_starter_catalog_upsert_reuses_existing_latin_identity_without_duplicates(): void
    {
        $plant = Plant::create([
            'name' => 'eggplant',
            'latin_name' => 'Solanum melongena',
            'source' => 'perenual',
            'external_id' => '7405',
        ]);

        app(\App\Support\PlantCatalogResetter::class)->seedStarterCatalog();

        $this->assertDatabaseCount('plants', 20);
        $this->assertDatabaseHas('plants', [
            'id' => $plant->id,
            'name' => 'Solanum melongena',
            'latin_name' => 'Solanum melongena',
            'source' => 'perenual',
            'external_id' => '7405',
        ]);
        $this->assertDatabaseHas('plant_synonyms', [
            'plant_id' => $plant->id,
            'local_name' => 'patlidzan',
            'display_name' => 'Patlidžan',
        ]);
    }
}

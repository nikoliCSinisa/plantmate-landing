<?php

namespace Tests\Feature;

use App\Models\Garden;
use App\Models\Plant;
use App\Models\PlantSynonym;
use App\Services\Plants\MockPlantProvider;
use App\Services\Plants\PlantProviderInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GardenPlantLibraryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('plant-providers.default_provider', 'mock');
        config()->set('services.wikidata.base_url', 'https://wikidata.test/w/api.php');
        config()->set('services.wikipedia.summary_base_url', 'https://wikipedia.test/api/rest_v1/page/summary');
        config()->set('services.gbif.base_url', 'https://gbif.test');
        $this->app->bind(PlantProviderInterface::class, function () {
            return new MockPlantProvider(config('plant-providers.providers.mock', []));
        });
        Http::fake([
            'https://wikidata.test/w/api.php*' => Http::response(['search' => [], 'entities' => []], 200),
            'https://wikipedia.test/api/rest_v1/page/summary/*' => Http::response([], 404),
        ]);
    }

    public function test_it_reuses_an_existing_plant_by_normalized_name(): void
    {
        $garden = Garden::create([
            'name' => 'Moja basta',
            'garden_type' => 'classic',
        ]);

        $plant = Plant::create([
            'name' => 'Paradajz',
        ]);

        $response = $this->postJson('/api/garden-plant-library', [
            'garden_id' => $garden->id,
            'plant_name' => '  paradajz  ',
            'latin_name' => 'Solanum lycopersicum',
            'category' => 'Povrce',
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
            'name' => 'Moja basta',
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
            'name' => 'Moja basta',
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

    public function test_it_reuses_existing_global_plant_by_latin_name_and_saves_local_name_as_synonym(): void
    {
        $garden = Garden::create([
            'name' => 'Moja basta',
            'garden_type' => 'classic',
        ]);

        $plant = Plant::create([
            'name' => 'Carrot',
            'latin_name' => 'Daucus carota',
            'source' => 'mock',
        ]);

        $response = $this->postJson('/api/garden-plant-library', [
            'garden_id' => $garden->id,
            'plant_name' => 'Carrot',
            'latin_name' => 'Daucus carota',
            'local_name' => 'Sargarepa',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('plant_id', $plant->id)
            ->assertJsonPath('plant.id', $plant->id)
            ->assertJsonPath('plant.latin_name', 'Daucus carota')
            ->assertJsonPath('custom_name', 'Šargarepa');

        $this->assertDatabaseCount('plants', 1);
        $this->assertDatabaseHas('garden_plant_library', [
            'garden_id' => $garden->id,
            'plant_id' => $plant->id,
            'custom_name' => 'Šargarepa',
        ]);
        $this->assertDatabaseHas('plant_synonyms', [
            'plant_id' => $plant->id,
            'local_name' => 'šargarepa',
            'search_name' => 'sargarepa',
            'display_name' => 'Šargarepa',
            'alias_type' => 'local_name',
            'source' => 'user',
        ]);
        $this->assertInstanceOf(PlantSynonym::class, $plant->fresh()->synonyms()->first());
    }

    public function test_it_preserves_matched_synonym_as_library_custom_name_when_adding_known_plant_by_name(): void
    {
        $garden = Garden::create([
            'name' => 'Moja basta',
            'garden_type' => 'classic',
        ]);

        $plant = Plant::create([
            'name' => 'Sweet basil',
            'latin_name' => 'Ocimum basilicum',
            'source' => 'mock',
        ]);

        PlantSynonym::create([
            'plant_id' => $plant->id,
            'local_name' => 'bosiljak',
            'search_name' => 'bosiljak',
            'provider_search_name' => 'ocimum basilicum',
            'display_name' => 'Bosiljak',
            'language' => 'sr',
        ]);

        $response = $this->postJson('/api/garden-plant-library', [
            'garden_id' => $garden->id,
            'plant_name' => 'Bosiljak',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('plant_id', $plant->id)
            ->assertJsonPath('custom_name', 'Bosiljak')
            ->assertJsonPath('plant.name', 'Sweet basil');

        $this->assertDatabaseHas('garden_plant_library', [
            'garden_id' => $garden->id,
            'plant_id' => $plant->id,
            'custom_name' => 'Bosiljak',
        ]);
        $this->assertDatabaseCount('plants', 1);
    }

    public function test_it_returns_unresolved_response_without_creating_global_plant_for_unknown_manual_library_flow(): void
    {
        $garden = Garden::create([
            'name' => 'Moja basta',
            'garden_type' => 'classic',
        ]);

        $response = $this->postJson('/api/garden-plant-library', [
            'garden_id' => $garden->id,
            'plant_name' => 'Nepoznata kultura',
            'latin_name' => 'Unknown species',
            'local_name' => 'Moja kultura',
        ]);

        $response
            ->assertStatus(422)
            ->assertJsonPath('manual_fallback', true)
            ->assertJsonPath('unresolved', true);

        $this->assertDatabaseCount('plants', 0);
        $this->assertDatabaseCount('garden_plant_library', 0);
    }

    public function test_it_updates_existing_canonical_plant_when_importing_selected_provider_candidate(): void
    {
        $garden = Garden::create([
            'name' => 'Moja basta',
            'garden_type' => 'classic',
        ]);

        $plant = Plant::create([
            'name' => 'Daucus carota',
            'latin_name' => 'Daucus carota',
            'source' => 'seed',
        ]);

        $response = $this->postJson('/api/garden-plant-library', [
            'garden_id' => $garden->id,
            'external_id' => 'mock-carrot',
            'plant_name' => 'carrot',
            'latin_name' => 'Daucus carota',
            'local_name' => 'Sargarepa',
            'category' => 'vegetable',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('plant_id', $plant->id)
            ->assertJsonPath('custom_name', 'Šargarepa')
            ->assertJsonPath('plant.latin_name', 'Daucus carota');

        $this->assertDatabaseCount('plants', 1);
        $this->assertDatabaseHas('plants', [
            'id' => $plant->id,
            'latin_name' => 'Daucus carota',
            'source' => 'seed',
            'external_id' => 'mock-carrot',
        ]);
        $this->assertDatabaseHas('plant_synonyms', [
            'plant_id' => $plant->id,
            'local_name' => 'šargarepa',
            'search_name' => 'sargarepa',
            'display_name' => 'Šargarepa',
            'alias_type' => 'local_name',
            'source' => 'user',
        ]);
    }

    public function test_it_renames_existing_library_entry_without_creating_a_duplicate_for_same_canonical_plant(): void
    {
        $garden = Garden::create([
            'name' => 'Moja basta',
            'garden_type' => 'classic',
        ]);

        $plant = Plant::create([
            'name' => 'Daucus carota',
            'latin_name' => 'Daucus carota',
            'source' => 'seed',
        ]);

        PlantSynonym::create([
            'plant_id' => $plant->id,
            'local_name' => 'mrkva',
            'search_name' => 'mrkva',
            'provider_search_name' => 'daucus carota',
            'display_name' => 'Mrkva',
            'language' => 'sr',
        ]);

        PlantSynonym::create([
            'plant_id' => $plant->id,
            'local_name' => 'sargarepa',
            'search_name' => 'sargarepa',
            'provider_search_name' => 'daucus carota',
            'display_name' => 'Šargarepa',
            'language' => 'sr',
        ]);

        $createdEntry = $this->postJson('/api/garden-plant-library', [
            'garden_id' => $garden->id,
            'plant_id' => $plant->id,
            'custom_name' => 'Mrkva',
            'local_name' => 'Mrkva',
        ])->assertCreated();

        $entryId = $createdEntry->json('id');

        $this->patchJson("/api/garden-plant-library/{$entryId}", [
            'custom_name' => 'Šargarepa',
            'local_name' => 'Šargarepa',
        ])
            ->assertOk()
            ->assertJsonPath('id', $entryId)
            ->assertJsonPath('plant_id', $plant->id)
            ->assertJsonPath('custom_name', 'Šargarepa')
            ->assertJsonPath('plant.latin_name', 'Daucus carota');

        $this->assertDatabaseCount('garden_plant_library', 1);
        $this->assertDatabaseHas('garden_plant_library', [
            'id' => $entryId,
            'garden_id' => $garden->id,
            'plant_id' => $plant->id,
            'custom_name' => 'Šargarepa',
        ]);
        $this->assertDatabaseCount('plants', 1);
    }

    public function test_it_normalizes_local_display_name_and_prevents_duplicate_alias_variants(): void
    {
        $garden = Garden::create([
            'name' => 'Moja basta',
            'garden_type' => 'classic',
        ]);

        $plant = Plant::create([
            'name' => 'Daucus carota',
            'latin_name' => 'Daucus carota',
            'source' => 'seed',
        ]);

        $response = $this->postJson('/api/garden-plant-library', [
            'garden_id' => $garden->id,
            'plant_id' => $plant->id,
            'custom_name' => '  SARGAREPA  ',
            'local_name' => '  SARGAREPA  ',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('custom_name', 'Šargarepa');

        $this->assertDatabaseHas('garden_plant_library', [
            'garden_id' => $garden->id,
            'plant_id' => $plant->id,
            'custom_name' => 'Šargarepa',
        ]);
        $this->assertDatabaseHas('plant_synonyms', [
            'plant_id' => $plant->id,
            'local_name' => 'šargarepa',
            'search_name' => 'sargarepa',
            'display_name' => 'Šargarepa',
        ]);

        $this->patchJson('/api/garden-plant-library/' . $response->json('id'), [
            'custom_name' => 'sargarepa',
            'local_name' => 'sargarepa',
        ])
            ->assertOk()
            ->assertJsonPath('custom_name', 'Šargarepa');

        $this->assertDatabaseCount('plant_synonyms', 1);
    }
}

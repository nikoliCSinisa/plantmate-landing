<?php

namespace Tests\Feature;

use App\Models\Plant;
use App\Models\PlantSynonym;
use App\Services\Plants\MockPlantProvider;
use App\Services\Plants\PlantProviderInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlantSearchTest extends TestCase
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

    public function test_it_returns_existing_local_plant_before_provider_lookup(): void
    {
        Plant::create([
            'name' => 'Paradajz',
            'source' => 'manual',
        ]);

        $response = $this->getJson('/api/plants/search?q=%20%20paradajz%20%20');

        $response
            ->assertOk()
            ->assertJsonPath('name', 'Paradajz')
            ->assertJsonPath('source', 'manual')
            ->assertJsonPath('result_source', 'manual');

        $this->assertDatabaseCount('plants', 1);
    }

    public function test_it_imports_missing_plant_from_configured_provider(): void
    {
        $response = $this->getJson('/api/plants/search?q=ruzmarin');

        $response
            ->assertOk()
            ->assertJsonPath('name', 'Ruzmarin')
            ->assertJsonPath('source', 'mock')
            ->assertJsonPath('result_source', 'provider')
            ->assertJsonPath('external_id', 'mock-ruzmarin');

        $this->assertDatabaseHas('plants', [
            'name' => 'Ruzmarin',
            'source' => 'mock',
            'external_id' => 'mock-ruzmarin',
        ]);
    }

    public function test_it_allows_manual_creation_via_manual_endpoint(): void
    {
        $response = $this->postJson('/api/plants/manual', [
            'name' => 'Matičnjak',
            'latin_name' => 'Melissa officinalis',
            'category' => 'Začin',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('name', 'Matičnjak')
            ->assertJsonPath('source', 'manual')
            ->assertJsonPath('result_source', 'manual');

        $this->assertDatabaseHas('plants', [
            'name' => 'Matičnjak',
            'source' => 'manual',
        ]);
    }

    public function test_search_returns_manual_fallback_hint_when_provider_has_no_match(): void
    {
        $response = $this->getJson('/api/plants/search?q=nepoznata-biljka');

        $response
            ->assertNotFound()
            ->assertJsonPath('manual_fallback', true);
    }

    public function test_it_uses_synonym_search_name_for_provider_lookup(): void
    {
        PlantSynonym::create([
            'local_name' => 'krompir',
            'search_name' => 'solanum tuberosum',
            'provider_search_name' => 'solanum tuberosum',
            'display_name' => 'Krompir',
            'language' => 'sr',
        ]);

        $response = $this->getJson('/api/plants/search?q=%20%20krompir%20%20');

        $response
            ->assertOk()
            ->assertJsonPath('name', 'Krompir')
            ->assertJsonPath('source', 'mock')
            ->assertJsonPath('result_source', 'provider')
            ->assertJsonPath('external_id', 'mock-potato');

        $this->assertDatabaseHas('plants', [
            'name' => 'Krompir',
            'source' => 'mock',
            'external_id' => 'mock-potato',
        ]);
    }

    public function test_it_preserves_local_display_name_for_ascii_synonym_matches(): void
    {
        PlantSynonym::create([
            'local_name' => 'sargarepa',
            'search_name' => 'carrot',
            'provider_search_name' => 'carrot',
            'display_name' => 'Šargarepa',
            'language' => 'sr',
        ]);

        $response = $this->getJson('/api/plants/search?q=%20%20šargarepa%20%20');

        $response
            ->assertOk()
            ->assertJsonPath('name', 'Šargarepa')
            ->assertJsonPath('source', 'mock')
            ->assertJsonPath('result_source', 'provider')
            ->assertJsonPath('external_id', 'mock-carrot');

        $this->assertDatabaseHas('plants', [
            'name' => 'Šargarepa',
            'source' => 'mock',
            'external_id' => 'mock-carrot',
        ]);
    }

    public function test_it_returns_local_result_source_for_provider_plant_already_saved_in_database(): void
    {
        Plant::create([
            'name' => 'Rotkvice',
            'source' => 'perenual',
            'external_id' => 'perenual-rotkvice',
        ]);

        $response = $this->getJson('/api/plants/search?q=rotkvice');

        $response
            ->assertOk()
            ->assertJsonPath('name', 'Rotkvice')
            ->assertJsonPath('source', 'perenual')
            ->assertJsonPath('result_source', 'local');
    }
}

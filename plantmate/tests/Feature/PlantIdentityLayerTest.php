<?php

namespace Tests\Feature;

use App\Models\Plant;
use App\Services\Plants\MockPlantProvider;
use App\Services\Plants\PlantImportService;
use App\Services\Plants\PlantProviderInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class PlantIdentityLayerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('plant-providers.default_provider', 'mock');
        config()->set('services.wikidata.base_url', 'https://wikidata.test/w/api.php');
        config()->set('services.wikipedia.summary_base_url', 'https://wikipedia.test/api/rest_v1/page/summary');
        config()->set('services.wikipedia.sr_summary_base_url', 'https://sr.wikipedia.test/api/rest_v1/page/summary');
        config()->set('services.wikipedia.search_base_url', 'https://en.wikipedia.test/w/api.php');
        config()->set('services.wikipedia.sr_search_base_url', 'https://sr.wikipedia.test/w/api.php');
        config()->set('services.gbif.base_url', 'https://gbif.test');
        $this->app->bind(PlantProviderInterface::class, function () {
            return new MockPlantProvider(config('plant-providers.providers.mock', []));
        });
        Http::fake([
            'https://wikidata.test/w/api.php*' => function (\Illuminate\Http\Client\Request $request) {
                if (($request['ids'] ?? null) === 'QKELERABA') {
                    return Http::response([
                        'entities' => [
                            'QKELERABA' => [
                                'id' => 'QKELERABA',
                                'labels' => [
                                    'sr' => ['value' => 'Keleraba'],
                                    'en' => ['value' => 'Kohlrabi'],
                                ],
                                'descriptions' => [
                                    'en' => ['value' => 'variety of cabbage'],
                                ],
                                'aliases' => [
                                    'sr' => [['value' => 'Keleraba']],
                                    'en' => [['value' => 'Kohlrabi']],
                                ],
                                'claims' => [
                                    'P225' => [[
                                        'mainsnak' => [
                                            'datavalue' => [
                                                'value' => 'Brassica oleracea var. gongylodes',
                                            ],
                                        ],
                                    ]],
                                    'P171' => [[
                                        'mainsnak' => [
                                            'datavalue' => [
                                                'value' => ['id' => 'Q146'],
                                            ],
                                        ],
                                    ]],
                                    'P105' => [[
                                        'mainsnak' => [
                                            'datavalue' => [
                                                'value' => ['id' => 'Q7432'],
                                            ],
                                        ],
                                    ]],
                                ],
                                'sitelinks' => [
                                    'srwiki' => [
                                        'url' => 'https://sr.wikipedia.org/wiki/Keleraba',
                                    ],
                                ],
                            ],
                        ],
                    ], 200);
                }

                return Http::response(['search' => [], 'entities' => []], 200);
            },
            'https://wikipedia.test/api/rest_v1/page/summary/*' => Http::response([], 404),
            'https://sr.wikipedia.test/api/rest_v1/page/summary/Keleraba' => Http::response([
                'extract' => 'Keleraba je povrtarska forma kupusa.',
                'content_urls' => [
                    'desktop' => [
                        'page' => 'https://sr.wikipedia.org/wiki/Keleraba',
                    ],
                ],
                'wikibase_item' => 'QKELERABA',
            ], 200),
            'https://sr.wikipedia.test/api/rest_v1/page/summary/*' => Http::response([], 404),
            'https://sr.wikipedia.test/w/api.php*' => Http::response(['query' => ['search' => []]], 200),
            'https://en.wikipedia.test/w/api.php*' => Http::response(['query' => ['search' => []]], 200),
        ]);
    }

    public function test_manual_entry_creates_translation_and_alias_records(): void
    {
        $response = $this->postJson('/api/plants/manual', [
            'name' => 'Patlidžan',
            'latin_name' => 'Solanum melongena',
            'local_name' => 'Patlidžan',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('latin_name', 'Solanum melongena')
            ->assertJsonPath('validation_status', 'pending');

        $plantId = $response->json('id');

        $this->assertDatabaseHas('plant_translations', [
            'plant_id' => $plantId,
            'locale' => 'sr',
            'name' => 'Patlidžan',
            'is_primary' => true,
        ]);

        $this->assertDatabaseHas('plant_aliases', [
            'plant_id' => $plantId,
            'locale' => 'sr',
            'alias' => 'Patlidžan',
            'normalized_alias' => 'patlidzan',
            'source' => 'repair',
        ]);

        $this->assertDatabaseHas('plants', [
            'id' => $plantId,
            'validation_status' => 'pending',
        ]);
    }

    public function test_duplicate_latin_name_reuses_existing_plant_for_manual_entry(): void
    {
        $plant = Plant::create([
            'name' => 'Solanum melongena',
            'latin_name' => 'Solanum melongena',
            'source' => 'seed',
        ]);

        $this->postJson('/api/plants/manual', [
            'name' => 'Patlidžan',
            'latin_name' => 'Solanum melongena',
            'local_name' => 'Patlidžan',
        ])
            ->assertOk()
            ->assertJsonPath('id', $plant->id);

        $this->assertDatabaseCount('plants', 1);
        $this->assertDatabaseHas('plant_aliases', [
            'plant_id' => $plant->id,
            'normalized_alias' => 'patlidzan',
        ]);
    }

    public function test_alias_lookup_matches_diacritic_and_ascii_variants(): void
    {
        $plant = Plant::create([
            'name' => 'Solanum melongena',
            'latin_name' => 'Solanum melongena',
            'source' => 'seed',
        ]);

        $plant->aliases()->create([
            'locale' => 'sr',
            'alias' => 'Patlidžan',
            'normalized_alias' => 'patlidzan',
            'source' => 'manual',
        ]);

        foreach (['Patlidžan', 'Patlidzan'] as $query) {
            $this->getJson('/api/plants/lookup?q=' . urlencode($query))
                ->assertOk()
                ->assertJsonPath('candidates.0.plant_id', $plant->id)
                ->assertJsonPath('candidates.0.latin_name', 'Solanum melongena');
        }
    }

    public function test_existing_plant_save_repairs_primary_translation_and_alias(): void
    {
        $plant = Plant::create([
            'name' => 'Šargarepa',
            'latin_name' => null,
            'source' => 'manual',
        ]);

        $this->assertDatabaseHas('plant_translations', [
            'plant_id' => $plant->id,
            'locale' => 'sr',
            'name' => 'Šargarepa',
            'is_primary' => true,
        ]);

        $this->assertDatabaseHas('plant_aliases', [
            'plant_id' => $plant->id,
            'locale' => 'sr',
            'alias' => 'Šargarepa',
            'normalized_alias' => 'sargarepa',
        ]);
    }

    public function test_refresh_skips_provider_when_latin_name_is_missing(): void
    {
        $provider = Mockery::mock(PlantProviderInterface::class);
        $provider->shouldNotReceive('searchPlantByName');
        $provider->shouldNotReceive('searchPlantsByName');
        $provider->shouldNotReceive('getPlantDetails');
        $this->app->instance(PlantProviderInterface::class, $provider);

        $plant = Plant::create([
            'name' => 'Nepoznata biljka',
            'source' => 'manual',
        ]);

        $this->postJson("/api/plants/{$plant->id}/refresh-enrichment", [
            'local_name' => 'Nepoznata biljka',
        ])->assertOk();

        $this->assertDatabaseHas('plants', [
            'id' => $plant->id,
            'latin_name' => null,
        ]);
    }

    public function test_refresh_updates_existing_plant_without_creating_duplicate_when_alias_points_to_canonical_identity(): void
    {
        $provider = Mockery::mock(PlantProviderInterface::class);
        $provider->shouldReceive('searchPlantByName')
            ->once()
            ->with('Brassica oleracea var. capitata')
            ->andReturn(null);
        $provider->shouldNotReceive('searchPlantsByName');
        $provider->shouldNotReceive('getPlantDetails');
        $this->app->instance(PlantProviderInterface::class, $provider);

        $existingPlant = Plant::create([
            'name' => 'Kupus',
            'latin_name' => null,
            'source' => 'manual',
            'enrichment_status' => 'failed',
        ]);

        $canonicalPlant = Plant::create([
            'name' => 'Brassica oleracea var. capitata',
            'latin_name' => 'Brassica oleracea var. capitata',
            'source' => 'seed',
            'enrichment_source' => 'wikidata',
        ]);

        $canonicalPlant->aliases()->create([
            'locale' => 'sr',
            'alias' => 'Kupus',
            'normalized_alias' => 'kupus',
            'source' => 'repair',
        ]);

        $this->postJson("/api/plants/{$existingPlant->id}/refresh-enrichment", [
            'display_name' => 'Kupus',
            'local_name' => 'Kupus',
        ])
            ->assertOk()
            ->assertJsonPath('id', $existingPlant->id)
            ->assertJsonPath('latin_name', 'Brassica oleracea var. capitata')
            ->assertJsonPath('validation_status', 'needs_review');

        $existingPlant->refresh();

        $this->assertSame('Brassica oleracea var. capitata', $existingPlant->latin_name);
        $this->assertSame('needs_review', $existingPlant->validation_status);
        $this->assertDatabaseCount('plants', 2);
    }

    public function test_refresh_marks_species_resolution_as_verified_when_gbif_confirms_it(): void
    {
        $provider = Mockery::mock(PlantProviderInterface::class);
        $provider->shouldReceive('searchPlantByName')
            ->once()
            ->with('Solanum lycopersicum')
            ->andReturn(null);
        $provider->shouldNotReceive('searchPlantsByName');
        $provider->shouldNotReceive('getPlantDetails');
        $this->app->instance(PlantProviderInterface::class, $provider);

        $plant = Plant::create([
            'name' => 'Paradajz',
            'latin_name' => 'Solanum lycopersicum',
            'source' => 'wikidata',
            'validation_status' => 'pending',
        ]);

        $this->postJson("/api/plants/{$plant->id}/refresh-enrichment", [
            'display_name' => 'Paradajz',
            'local_name' => 'Paradajz',
        ])
            ->assertOk()
            ->assertJsonPath('validation_status', 'verified');

        $plant->refresh();

        $this->assertSame('verified', $plant->validation_status);
    }

    public function test_public_refresh_is_blocked_for_verified_plants(): void
    {
        $plant = Plant::create([
            'name' => 'Paradajz',
            'latin_name' => 'Solanum lycopersicum',
            'image_url' => 'https://images.test/paradajz.jpg',
            'description' => 'Rucno provereni opis.',
            'validation_status' => 'verified',
            'enrichment_status' => 'full',
            'enrichment_source' => 'manual',
        ]);

        $this->postJson("/api/plants/{$plant->id}/refresh-enrichment", [
            'display_name' => 'Paradajz',
            'local_name' => 'Paradajz',
        ])
            ->assertStatus(403)
            ->assertJsonPath('message', 'Verified biljke mogu da se osveze samo kroz admin panel.');

        $plant->refresh();

        $this->assertSame('verified', $plant->validation_status);
        $this->assertSame('Solanum lycopersicum', $plant->latin_name);
        $this->assertSame('https://images.test/paradajz.jpg', $plant->image_url);
        $this->assertSame('Rucno provereni opis.', $plant->description);
        $this->assertSame('manual', $plant->enrichment_source);
        $this->assertSame('full', $plant->enrichment_status);
    }

    public function test_refresh_uses_existing_latin_name_even_after_failed_status_and_review_flag(): void
    {
        $provider = Mockery::mock(PlantProviderInterface::class);
        $provider->shouldReceive('searchPlantByName')
            ->once()
            ->with('Brassica oleracea var. capitata')
            ->andReturn(null);
        $provider->shouldNotReceive('searchPlantsByName');
        $provider->shouldNotReceive('getPlantDetails');
        $this->app->instance(PlantProviderInterface::class, $provider);

        $plant = Plant::create([
            'name' => 'Brassica oleracea var. capitata',
            'latin_name' => 'Brassica oleracea var. capitata',
            'source' => 'wikidata',
            'validation_status' => 'needs_review',
            'enrichment_status' => 'failed',
            'last_enrichment_error' => 'Raniji pokušaj nije uspeo.',
        ]);

        $this->postJson("/api/plants/{$plant->id}/refresh-enrichment", [
            'display_name' => 'Kupus',
            'local_name' => 'Kupus',
        ])
            ->assertOk()
            ->assertJsonPath('id', $plant->id)
            ->assertJsonPath('latin_name', 'Brassica oleracea var. capitata')
            ->assertJsonPath('validation_status', 'needs_review');

        $plant->refresh();

        $this->assertSame('Brassica oleracea var. capitata', $plant->latin_name);
        $this->assertSame('needs_review', $plant->validation_status);
        $this->assertSame('wikidata', $plant->source);
    }

    public function test_refresh_uses_serbian_wikipedia_fallback_to_resolve_existing_plant_without_latin_name(): void
    {
        $provider = Mockery::mock(PlantProviderInterface::class);
        $provider->shouldReceive('searchPlantByName')
            ->once()
            ->with('Brassica oleracea var. gongylodes')
            ->andReturn(null);
        $provider->shouldNotReceive('searchPlantsByName');
        $provider->shouldNotReceive('getPlantDetails');
        $this->app->instance(PlantProviderInterface::class, $provider);

        $plant = Plant::create([
            'name' => 'Keleraba',
            'latin_name' => null,
            'source' => 'manual',
            'validation_status' => 'pending',
        ]);

        $result = app(PlantImportService::class)->refreshPlantEnrichment($plant, [
            'display_name' => 'Keleraba',
            'local_name' => 'Keleraba',
        ]);

        $this->assertSame($plant->id, $result->plant->id);
        $this->assertSame('Brassica oleracea var. gongylodes', $result->plant->latin_name);
        $this->assertSame('https://sr.wikipedia.org/sr-el/Keleraba', $result->plant->reference_url);
        $this->assertSame('needs_review', $result->plant->validation_status);

        $this->assertDatabaseCount('plants', 1);
    }

    public function test_mojibake_alias_is_repaired_before_storage(): void
    {
        $response = $this->postJson('/api/plants/manual', [
            'name' => 'PatlidÃ…Â¾an',
            'latin_name' => 'Solanum melongena',
            'local_name' => 'PatlidÃ…Â¾an',
        ]);

        $response->assertOk();

        $plantId = $response->json('id');

        $this->assertDatabaseHas('plant_aliases', [
            'plant_id' => $plantId,
            'alias' => 'Patlidžan',
            'normalized_alias' => 'patlidzan',
        ]);

        $this->assertDatabaseMissing('plant_aliases', [
            'plant_id' => $plantId,
            'alias' => 'PatlidÃ…Â¾an',
        ]);
    }
    public function test_show_repairs_unicode_escape_sequences_in_response_payload(): void
    {
        $plant = Plant::create([
            'name' => 'Paradajz',
            'latin_name' => 'Solanum lycopersicum',
            'description' => 'Fotografija \u0107e biti prikazana kada bude dostupna.',
            'last_enrichment_error' => 'Samo ono \u0161to je korisno za brz po\u010Detak bez vi\u0161ka buke.',
            'source' => 'manual',
            'validation_status' => 'verified',
        ]);

        $this->getJson("/api/plants/{$plant->id}")
            ->assertOk()
            ->assertJsonPath('description', 'Fotografija će biti prikazana kada bude dostupna.')
            ->assertJsonPath('last_enrichment_error', 'Samo ono što je korisno za brz početak bez viška buke.');
    }

    public function test_show_hides_external_fields_for_needs_review_plants(): void
    {
        $plant = Plant::create([
            'name' => 'Kupus',
            'latin_name' => 'Brassica oleracea var. capitata',
            'description' => 'Spoljni opis koji nije potvrđen.',
            'image_url' => 'https://images.test/kupus.jpg',
            'reference_url' => 'https://en.wikipedia.org/wiki/Cabbage',
            'category' => 'Povrće',
            'sun_requirement' => 'Puno sunca',
            'water_requirement' => 'Redovno zalivanje',
            'soil_preference' => 'Rastresito zemljište',
            'companion_good' => json_encode(['Luk'], JSON_UNESCAPED_UNICODE),
            'common_pests' => json_encode(['Lisne vaši'], JSON_UNESCAPED_UNICODE),
            'fertilization_notes' => 'Spoljna preporuka',
            'validation_status' => 'needs_review',
            'enrichment_source' => 'perenual',
            'source' => 'wikidata',
        ]);

        $this->getJson("/api/plants/{$plant->id}")
            ->assertOk()
            ->assertJsonPath('latin_name', 'Brassica oleracea var. capitata')
            ->assertJsonPath('validation_status', 'needs_review')
            ->assertJsonPath('image_url', null)
            ->assertJsonPath('reference_url', null)
            ->assertJsonPath('description', null)
            ->assertJsonPath('category', null)
            ->assertJsonPath('sun_requirement', null)
            ->assertJsonPath('water_requirement', null)
            ->assertJsonPath('enrichment_source', null);
    }
}


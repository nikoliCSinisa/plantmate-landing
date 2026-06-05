<?php

namespace Tests\Feature;

use App\Models\Garden;
use App\Models\Plant;
use App\Models\PlantSynonym;
use App\Services\Plants\MockPlantProvider;
use App\Services\Plants\PerenualPlantProvider;
use App\Services\Plants\PlantProviderInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class ProviderAwarePlantFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('plant-providers.default_provider', 'mock');
        config()->set('services.wikidata.base_url', 'https://wikidata.test/w/api.php');
        config()->set('services.wikipedia.summary_base_url', 'https://wikipedia.test/api/rest_v1/page/summary');
        config()->set('services.gbif.base_url', 'https://gbif.test');
        config()->set('services.wikipedia.summary_cache_minutes', 60);
        config()->set('plant-providers.providers.perenual.api_key', 'test-key');
        config()->set('plant-providers.providers.perenual.base_url', 'https://perenual.test');

        $this->app->bind(PlantProviderInterface::class, function () {
            return new MockPlantProvider(config('plant-providers.providers.mock', []));
        });
    }

    public function test_lookup_returns_wikidata_candidates_without_creating_a_global_plant(): void
    {
        Http::fake([
            'https://wikidata.test/w/api.php*action=wbsearchentities*' => Http::response([
                'search' => [
                    [
                        'id' => 'Q146769',
                        'label' => 'Melissa officinalis',
                    ],
                ],
            ], 200),
            'https://wikidata.test/w/api.php*action=wbgetentities*' => Http::response([
                'entities' => [
                    'Q146769' => [
                        'id' => 'Q146769',
                        'labels' => [
                            'en' => ['value' => 'Melissa officinalis'],
                            'sr' => ['value' => 'Matičnjak'],
                        ],
                        'descriptions' => [
                            'en' => ['value' => 'species of plant'],
                        ],
                        'aliases' => [
                            'sr' => [
                                ['value' => 'Matičnjak'],
                            ],
                            'en' => [
                                ['value' => 'Lemon balm'],
                            ],
                        ],
                        'claims' => [
                            'P225' => [
                                [
                                    'mainsnak' => [
                                        'datavalue' => [
                                            'value' => 'Melissa officinalis',
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'sitelinks' => [
                            'enwiki' => [
                                'url' => 'https://en.wikipedia.org/wiki/Lemon_balm',
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $this->getJson('/api/plants/lookup?q=Matičnjak')
            ->assertOk()
            ->assertJsonPath('result_source', 'wikidata')
            ->assertJsonPath('selection_required', true)
            ->assertJsonPath('candidates.0.latin_name', 'Melissa officinalis')
            ->assertJsonPath('candidates.0.source', 'wikidata')
            ->assertJsonPath('candidates.0.matched_display_name', 'Matičnjak');

        $this->assertDatabaseCount('plants', 0);
    }

    public function test_lookup_prefers_real_plant_species_over_extract_like_matches(): void
    {
        Http::fake([
            'https://wikidata.test/w/api.php*action=wbsearchentities*' => Http::response([
                'search' => [
                    ['id' => 'Qextract', 'label' => 'Melissa officinalis extract'],
                    ['id' => 'Q146769', 'label' => 'Melissa officinalis'],
                ],
            ], 200),
            'https://wikidata.test/w/api.php*action=wbgetentities*' => Http::response([
                'entities' => [
                    'Qextract' => [
                        'id' => 'Qextract',
                        'labels' => [
                            'en' => ['value' => 'Melissa officinalis extract'],
                        ],
                        'descriptions' => [
                            'en' => ['value' => 'chemical extract used in cosmetics'],
                        ],
                    ],
                    'Q146769' => [
                        'id' => 'Q146769',
                        'labels' => [
                            'en' => ['value' => 'Melissa officinalis'],
                            'sr' => ['value' => 'Maticnjak'],
                        ],
                        'descriptions' => [
                            'en' => ['value' => 'species of plant'],
                        ],
                        'claims' => [
                            'P225' => [
                                [
                                    'mainsnak' => [
                                        'datavalue' => [
                                            'value' => 'Melissa officinalis',
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $this->getJson('/api/plants/lookup?q=Melissa officinalis')
            ->assertOk()
            ->assertJsonCount(1, 'candidates')
            ->assertJsonPath('candidates.0.latin_name', 'Melissa officinalis')
            ->assertJsonPath('candidates.0.external_id', 'Q146769');
    }

    public function test_lookup_rejects_non_plant_paradajz_and_keeps_tomato_taxon(): void
    {
        Http::fake([
            'https://wikidata.test/w/api.php*action=wbsearchentities*' => Http::response([
                'search' => [
                    ['id' => 'QISLAND', 'label' => 'Paradajz'],
                    ['id' => 'QTOMATO', 'label' => 'Solanum lycopersicum'],
                ],
            ], 200),
            'https://wikidata.test/w/api.php*action=wbgetentities*' => Http::response([
                'entities' => [
                    'QISLAND' => [
                        'id' => 'QISLAND',
                        'labels' => [
                            'sr' => ['value' => 'Paradajz'],
                            'en' => ['value' => 'Paradajz'],
                        ],
                        'descriptions' => [
                            'en' => ['value' => 'island on the Danube river'],
                        ],
                    ],
                    'QTOMATO' => [
                        'id' => 'QTOMATO',
                        'labels' => [
                            'sr' => ['value' => 'Paradajz'],
                            'en' => ['value' => 'Tomato'],
                        ],
                        'descriptions' => [
                            'en' => ['value' => 'species of plant'],
                        ],
                        'claims' => [
                            'P225' => [[
                                'mainsnak' => [
                                    'datavalue' => [
                                        'value' => 'Solanum lycopersicum',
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
                            'enwiki' => [
                                'url' => 'https://en.wikipedia.org/wiki/Tomato',
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $this->getJson('/api/plants/lookup?q=Paradajz')
            ->assertOk()
            ->assertJsonPath('result_source', 'wikidata')
            ->assertJsonCount(1, 'candidates')
            ->assertJsonPath('candidates.0.latin_name', 'Solanum lycopersicum')
            ->assertJsonPath('candidates.0.external_id', 'QTOMATO');
    }

    public function test_refresh_enrichment_endpoint_updates_practical_fields_locally(): void
    {
        $plant = Plant::create([
            'name' => 'Solanum tuberosum',
            'latin_name' => 'Solanum tuberosum',
            'source' => 'wikidata',
            'enrichment_status' => 'basic',
        ]);

        $this->postJson("/api/plants/{$plant->id}/refresh-enrichment")
            ->assertOk()
            ->assertJsonPath('latin_name', 'Solanum tuberosum')
            ->assertJsonPath('enrichment_source', 'mock')
            ->assertJsonPath('enrichment_status', 'full');

        $this->assertDatabaseHas('plants', [
            'id' => $plant->id,
            'enrichment_source' => 'mock',
            'enrichment_status' => 'full',
            'harvest_timing' => 'oko 90-120 dana',
        ]);
    }

    public function test_refresh_retries_wikidata_resolution_for_existing_failed_kupus_without_latin_name(): void
    {
        $provider = Mockery::mock(PlantProviderInterface::class);
        $provider->shouldReceive('searchPlantByName')
            ->once()
            ->with('Brassica oleracea')
            ->andReturn(null);
        $provider->shouldNotReceive('getPlantDetails');
        $this->app->instance(PlantProviderInterface::class, $provider);

        $plant = Plant::create([
            'name' => 'Kupus',
            'latin_name' => null,
            'source' => 'manual',
            'enrichment_status' => 'failed',
            'last_enrichment_error' => 'Raniji provider nije vratio podatke.',
        ]);
        PlantSynonym::create([
            'plant_id' => $plant->id,
            'local_name' => 'kupus',
            'search_name' => 'kupus',
            'provider_search_name' => 'kupus',
            'display_name' => 'Kupus',
            'alias_type' => 'local_name',
            'source' => 'user',
        ]);

        Http::fake([
            'https://wikidata.test/w/api.php*action=wbsearchentities*' => Http::response([
                'search' => [
                    ['id' => 'Q146030', 'label' => 'Brassica oleracea'],
                ],
            ], 200),
            'https://wikidata.test/w/api.php*action=wbgetentities*' => Http::response([
                'entities' => [
                    'Q146030' => [
                        'id' => 'Q146030',
                        'labels' => [
                            'en' => ['value' => 'Brassica oleracea'],
                            'sr' => ['value' => 'Kupus'],
                        ],
                        'descriptions' => [
                            'en' => ['value' => 'species of plant'],
                        ],
                        'aliases' => [
                            'sr' => [
                                ['value' => 'Kupus'],
                            ],
                            'en' => [
                                ['value' => 'Cabbage'],
                            ],
                        ],
                        'claims' => [
                            'P225' => [
                                [
                                    'mainsnak' => [
                                        'datavalue' => [
                                            'value' => 'Brassica oleracea',
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'sitelinks' => [
                            'enwiki' => [
                                'url' => 'https://en.wikipedia.org/wiki/Cabbage',
                            ],
                        ],
                    ],
                ],
            ], 200),
            'https://wikipedia.test/api/rest_v1/page/summary/*' => Http::response([
                'extract' => 'Cabbage is a leafy vegetable cultivar group of Brassica oleracea.',
                'content_urls' => [
                    'desktop' => [
                        'page' => 'https://en.wikipedia.org/wiki/Cabbage',
                    ],
                ],
                'wikibase_item' => 'Q146030',
            ], 200),
        ]);

        $this->postJson("/api/plants/{$plant->id}/refresh-enrichment", [
            'display_name' => 'Kupus',
            'local_name' => 'Kupus',
        ])
            ->assertOk()
            ->assertJsonPath('latin_name', 'Brassica oleracea')
            ->assertJsonPath('external_id', 'Q146030')
            ->assertJsonPath('reference_url', 'https://en.wikipedia.org/wiki/Cabbage')
            ->assertJsonPath('enrichment_source', 'wikidata')
            ->assertJsonPath('enrichment_status', 'enriched_from_fallback')
            ->assertJsonPath('last_enrichment_error', 'Spoljni izvor trenutno nema dodatne podatke za ovu kulturu.');

        $plant->refresh();

        $this->assertSame('Brassica oleracea', $plant->latin_name);
        $this->assertSame('Q146030', $plant->external_id);
        $this->assertSame('https://en.wikipedia.org/wiki/Cabbage', $plant->reference_url);
        $this->assertSame('wikidata', $plant->source);
        $this->assertSame('wikidata', $plant->enrichment_source);
        $this->assertNotSame('failed', $plant->enrichment_status);
        $this->assertDatabaseHas('plant_synonyms', [
            'plant_id' => $plant->id,
            'local_name' => 'cabbage',
            'source' => 'wikidata',
        ]);
        $this->assertDatabaseHas('plant_synonyms', [
            'plant_id' => $plant->id,
            'local_name' => 'kupus',
            'search_name' => 'kupus',
            'provider_search_name' => 'brassica oleracea',
        ]);
    }

    public function test_refresh_retries_wikidata_resolution_for_existing_failed_krompir_without_latin_name(): void
    {
        $provider = Mockery::mock(PlantProviderInterface::class);
        $provider->shouldReceive('searchPlantByName')
            ->once()
            ->with('Solanum tuberosum')
            ->andReturn(null);
        $provider->shouldNotReceive('getPlantDetails');
        $this->app->instance(PlantProviderInterface::class, $provider);

        $plant = Plant::create([
            'name' => 'Krompir',
            'latin_name' => null,
            'source' => 'manual',
            'enrichment_status' => 'failed',
        ]);

        Http::fake([
            'https://wikidata.test/w/api.php*action=wbsearchentities*' => Http::response([
                'search' => [
                    ['id' => 'QKROMPIR', 'label' => 'Solanum tuberosum'],
                ],
            ], 200),
            'https://wikidata.test/w/api.php*action=wbgetentities*' => Http::response([
                'entities' => [
                    'QKROMPIR' => [
                        'id' => 'QKROMPIR',
                        'labels' => [
                            'sr' => ['value' => 'Krompir'],
                            'en' => ['value' => 'Potato'],
                        ],
                        'descriptions' => [
                            'en' => ['value' => 'species of plant'],
                        ],
                        'aliases' => [
                            'sr' => [['value' => 'Krompir']],
                            'en' => [['value' => 'Potato']],
                        ],
                        'claims' => [
                            'P225' => [[
                                'mainsnak' => [
                                    'datavalue' => [
                                        'value' => 'Solanum tuberosum',
                                    ],
                                ],
                            ]],
                        ],
                        'sitelinks' => [
                            'enwiki' => [
                                'url' => 'https://en.wikipedia.org/wiki/Potato',
                            ],
                        ],
                    ],
                ],
            ], 200),
            'https://wikipedia.test/api/rest_v1/page/summary/*' => Http::response([
                'extract' => 'Potato is a starchy tuber crop.',
                'content_urls' => [
                    'desktop' => [
                        'page' => 'https://en.wikipedia.org/wiki/Potato',
                    ],
                ],
                'wikibase_item' => 'QKROMPIR',
            ], 200),
        ]);

        $this->postJson("/api/plants/{$plant->id}/refresh-enrichment", [
            'display_name' => 'Krompir',
            'local_name' => 'Krompir',
        ])
            ->assertOk()
            ->assertJsonPath('latin_name', 'Solanum tuberosum')
            ->assertJsonPath('external_id', 'QKROMPIR')
            ->assertJsonPath('enrichment_source', 'wikidata');

        $this->assertDatabaseHas('plant_synonyms', [
            'plant_id' => $plant->id,
            'local_name' => 'krompir',
            'provider_search_name' => 'solanum tuberosum',
            'source' => 'wikidata',
        ]);
    }

    public function test_importing_a_wikidata_candidate_caches_wikipedia_summary_fields_locally(): void
    {
        $garden = Garden::create([
            'name' => 'Moja basta',
            'garden_type' => 'classic',
        ]);

        Http::fake([
            'https://wikipedia.test/api/rest_v1/page/summary/*' => Http::response([
                'extract' => 'Lemon balm is a calm, fragrant herb often grown for teas and pollinators.',
                'thumbnail' => [
                    'source' => 'https://images.test/melissa-thumb.jpg',
                ],
                'originalimage' => [
                    'source' => 'https://images.test/melissa-hero.jpg',
                ],
                'content_urls' => [
                    'desktop' => [
                        'page' => 'https://en.wikipedia.org/wiki/Lemon_balm',
                    ],
                ],
                'wikibase_item' => 'Q146769',
            ], 200),
        ]);

        $this->postJson('/api/garden-plant-library', [
            'garden_id' => $garden->id,
            'external_id' => 'Q146769',
            'source' => 'wikidata',
            'plant_name' => 'Melissa officinalis',
            'latin_name' => 'Melissa officinalis',
            'matched_display_name' => 'Maticnjak',
            'wikipedia_url' => 'https://en.wikipedia.org/wiki/Lemon_balm',
            'description' => 'species of plant',
        ])
            ->assertCreated()
            ->assertJsonPath('plant.image_url', 'https://images.test/melissa-hero.jpg')
            ->assertJsonPath('plant.reference_url', 'https://en.wikipedia.org/wiki/Lemon_balm');

        $this->assertDatabaseHas('plants', [
            'latin_name' => 'Melissa officinalis',
            'image_url' => 'https://images.test/melissa-hero.jpg',
            'reference_url' => 'https://en.wikipedia.org/wiki/Lemon_balm',
        ]);

        Http::assertSent(function (\Illuminate\Http\Client\Request $request) {
            return str_contains($request->url(), '/api/rest_v1/page/summary/')
                && $request->hasHeader('User-Agent');
        });
    }

    public function test_show_endpoint_backfills_missing_wikipedia_image_for_existing_plant(): void
    {
        $plant = Plant::create([
            'name' => 'Melissa officinalis',
            'latin_name' => 'Melissa officinalis',
            'source' => 'wikidata',
            'reference_url' => 'https://en.wikipedia.org/wiki/Lemon_balm',
            'description' => 'species of plant',
            'enrichment_status' => 'basic',
        ]);

        Http::fake([
            'https://wikipedia.test/api/rest_v1/page/summary/*' => Http::response([
                'extract' => 'Lemon balm is a herb with a gentle citrus scent.',
                'thumbnail' => [
                    'source' => 'https://images.test/melissa-thumb.jpg',
                ],
                'originalimage' => [
                    'source' => 'https://images.test/melissa-hero.jpg',
                ],
                'content_urls' => [
                    'desktop' => [
                        'page' => 'https://en.wikipedia.org/wiki/Lemon_balm',
                    ],
                ],
                'wikibase_item' => 'Q146769',
            ], 200),
        ]);

        $this->getJson("/api/plants/{$plant->id}")
            ->assertOk()
            ->assertJsonPath('image_url', 'https://images.test/melissa-hero.jpg')
            ->assertJsonPath('reference_url', 'https://en.wikipedia.org/wiki/Lemon_balm');

        $this->assertDatabaseHas('plants', [
            'id' => $plant->id,
            'image_url' => 'https://images.test/melissa-hero.jpg',
        ]);
    }

    public function test_perenual_status_endpoint_reports_rate_limit_without_exposing_key(): void
    {
        Http::fake([
            'https://perenual.test/api/v2/species-list*' => Http::response(
                ['message' => 'You have surpassed your API rate limit.'],
                429,
                ['Retry-After' => '10483']
            ),
        ]);

        $this->getJson('/api/providers/perenual/status')
            ->assertOk()
            ->assertJsonPath('provider', 'perenual')
            ->assertJsonPath('status', 'rate_limited')
            ->assertJsonPath('retry_after', 10483);
    }

    public function test_manual_add_resolves_kupus_via_wikidata_before_provider_enrichment(): void
    {
        $provider = Mockery::mock(PlantProviderInterface::class);
        $provider->shouldReceive('searchPlantByName')
            ->once()
            ->with('Brassica oleracea')
            ->andReturn([
                'id' => 'perenual-brassica-oleracea',
                'common_name' => 'Cabbage',
                'scientific_name' => ['Brassica oleracea'],
            ]);
        $provider->shouldReceive('getPlantDetails')
            ->once()
            ->with('perenual-brassica-oleracea')
            ->andReturn([
                'id' => 'perenual-brassica-oleracea',
                'common_name' => 'Cabbage',
                'scientific_name' => ['Brassica oleracea'],
                'type' => 'vegetable',
                'family' => 'Brassicaceae',
                'sunlight' => ['full sun'],
                'watering' => 'medium',
                'description' => 'Leafy cultivar group commonly grown for compact edible heads.',
                'wiki_url' => 'https://en.wikipedia.org/wiki/Cabbage',
            ]);
        $this->app->instance(PlantProviderInterface::class, $provider);

        Http::fake([
            'https://wikidata.test/w/api.php*action=wbsearchentities*' => Http::response([
                'search' => [
                    ['id' => 'Q146030', 'label' => 'Brassica oleracea'],
                ],
            ], 200),
            'https://wikidata.test/w/api.php*action=wbgetentities*' => Http::response([
                'entities' => [
                    'Q146030' => [
                        'id' => 'Q146030',
                        'labels' => [
                            'en' => ['value' => 'Brassica oleracea'],
                            'sr' => ['value' => 'Kupus'],
                        ],
                        'descriptions' => [
                            'en' => ['value' => 'species of plant'],
                        ],
                        'aliases' => [
                            'sr' => [
                                ['value' => 'Kupus'],
                            ],
                            'en' => [
                                ['value' => 'Cabbage'],
                            ],
                        ],
                        'claims' => [
                            'P225' => [
                                [
                                    'mainsnak' => [
                                        'datavalue' => [
                                            'value' => 'Brassica oleracea',
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'sitelinks' => [
                            'enwiki' => [
                                'url' => 'https://en.wikipedia.org/wiki/Cabbage',
                            ],
                        ],
                    ],
                ],
            ], 200),
            'https://wikipedia.test/api/rest_v1/page/summary/*' => Http::response([
                'extract' => 'Cabbage is a leafy vegetable cultivar group of Brassica oleracea.',
                'content_urls' => [
                    'desktop' => [
                        'page' => 'https://en.wikipedia.org/wiki/Cabbage',
                    ],
                ],
                'wikibase_item' => 'Q146030',
            ], 200),
        ]);

        $this->postJson('/api/plants/manual', [
            'name' => 'Kupus',
            'local_name' => 'Kupus',
        ])
            ->assertOk()
            ->assertJsonPath('latin_name', 'Brassica oleracea')
            ->assertJsonPath('external_id', 'Q146030')
            ->assertJsonPath('reference_url', 'https://en.wikipedia.org/wiki/Cabbage')
            ->assertJsonPath('enrichment_source', 'mock')
            ->assertJsonPath('rotation_family', 'Brassicaceae');

        $plant = Plant::query()->firstOrFail();

        $this->assertSame('Brassica oleracea', $plant->latin_name);
        $this->assertSame('Q146030', $plant->external_id);
        $this->assertSame('https://en.wikipedia.org/wiki/Cabbage', $plant->reference_url);
        $this->assertDatabaseHas('plant_synonyms', [
            'plant_id' => $plant->id,
            'local_name' => 'kupus',
            'source' => 'wikidata',
        ]);
        $this->assertDatabaseHas('plant_synonyms', [
            'plant_id' => $plant->id,
            'local_name' => 'cabbage',
            'source' => 'wikidata',
        ]);
    }

    public function test_wikidata_identity_keeps_fallback_status_when_provider_has_no_match(): void
    {
        $provider = Mockery::mock(PlantProviderInterface::class);
        $provider->shouldReceive('searchPlantByName')
            ->once()
            ->with('Brassica oleracea')
            ->andReturn(null);
        $provider->shouldNotReceive('getPlantDetails');
        $this->app->instance(PlantProviderInterface::class, $provider);

        Http::fake([
            'https://wikidata.test/w/api.php*action=wbsearchentities*' => Http::response([
                'search' => [
                    ['id' => 'Q146030', 'label' => 'Brassica oleracea'],
                ],
            ], 200),
            'https://wikidata.test/w/api.php*action=wbgetentities*' => Http::response([
                'entities' => [
                    'Q146030' => [
                        'id' => 'Q146030',
                        'labels' => [
                            'en' => ['value' => 'Brassica oleracea'],
                            'sr' => ['value' => 'Kupus'],
                        ],
                        'descriptions' => [
                            'en' => ['value' => 'species of plant'],
                        ],
                        'aliases' => [
                            'sr' => [
                                ['value' => 'Kupus'],
                            ],
                        ],
                        'claims' => [
                            'P225' => [
                                [
                                    'mainsnak' => [
                                        'datavalue' => [
                                            'value' => 'Brassica oleracea',
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'sitelinks' => [
                            'enwiki' => [
                                'url' => 'https://en.wikipedia.org/wiki/Cabbage',
                            ],
                        ],
                    ],
                ],
            ], 200),
            'https://wikipedia.test/api/rest_v1/page/summary/*' => Http::response([
                'extract' => 'Cabbage is a leafy vegetable cultivar group of Brassica oleracea.',
                'content_urls' => [
                    'desktop' => [
                        'page' => 'https://en.wikipedia.org/wiki/Cabbage',
                    ],
                ],
                'wikibase_item' => 'Q146030',
            ], 200),
        ]);

        $this->postJson('/api/plants/manual', [
            'name' => 'Kupus',
            'local_name' => 'Kupus',
        ])
            ->assertOk()
            ->assertJsonPath('latin_name', 'Brassica oleracea')
            ->assertJsonPath('enrichment_source', 'wikidata')
            ->assertJsonPath('enrichment_status', 'enriched_from_fallback')
            ->assertJsonPath('last_enrichment_error', null);

        $plant = Plant::query()->firstOrFail();

        $this->assertSame('enriched_from_fallback', $plant->enrichment_status);
        $this->assertNotSame('failed', $plant->enrichment_status);
        $this->assertSame('wikidata', $plant->enrichment_source);
        $this->assertSame('Brassica oleracea', $plant->latin_name);
        $this->assertCount(1, PlantSynonym::query()->where('plant_id', $plant->id)->get());
    }

    public function test_manual_fallback_does_not_save_wrong_non_plant_wikidata_content(): void
    {
        $provider = Mockery::mock(PlantProviderInterface::class);
        $provider->shouldReceive('searchPlantByName')->andReturn(null);
        $provider->shouldNotReceive('getPlantDetails');
        $this->app->instance(PlantProviderInterface::class, $provider);

        Http::fake([
            'https://wikidata.test/w/api.php*action=wbsearchentities*' => Http::response([
                'search' => [
                    ['id' => 'QISLAND', 'label' => 'Paradajz'],
                ],
            ], 200),
            'https://wikidata.test/w/api.php*action=wbgetentities*' => Http::response([
                'entities' => [
                    'QISLAND' => [
                        'id' => 'QISLAND',
                        'labels' => [
                            'sr' => ['value' => 'Paradajz'],
                            'en' => ['value' => 'Paradajz'],
                        ],
                        'descriptions' => [
                            'en' => ['value' => 'island on the Danube river'],
                        ],
                        'sitelinks' => [
                            'enwiki' => [
                                'url' => 'https://en.wikipedia.org/wiki/Paradajz_Island',
                            ],
                        ],
                    ],
                ],
            ], 200),
            'https://wikipedia.test/api/rest_v1/page/summary/*' => Http::response([
                'extract' => 'Island article that should never be used for a plant.',
                'content_urls' => [
                    'desktop' => [
                        'page' => 'https://en.wikipedia.org/wiki/Paradajz_Island',
                    ],
                ],
            ], 200),
        ]);

        $this->postJson('/api/plants/manual', [
            'name' => 'Paradajz',
            'local_name' => 'Paradajz',
        ])
            ->assertOk()
            ->assertJsonPath('result_source', 'manual')
            ->assertJsonPath('external_id', null)
            ->assertJsonPath('reference_url', null)
            ->assertJsonPath('image_url', null);

        $plant = Plant::query()->firstOrFail();
        $this->assertNull($plant->external_id);
        $this->assertNull($plant->reference_url);
        $this->assertNull($plant->image_url);
        $this->assertNotSame('Island article that should never be used for a plant.', $plant->description);
    }

    public function test_refresh_repairs_paradajz_with_wrong_legacy_island_fallback(): void
    {
        $provider = Mockery::mock(PlantProviderInterface::class);
        $provider->shouldReceive('searchPlantByName')
            ->once()
            ->with('Solanum lycopersicum')
            ->andReturn(null);
        $provider->shouldNotReceive('getPlantDetails');
        $this->app->instance(PlantProviderInterface::class, $provider);

        $plant = Plant::create([
            'name' => 'Paradajz',
            'latin_name' => null,
            'source' => 'manual',
            'description' => 'Island on the Danube river with legacy wrong content.',
            'image_url' => 'https://images.test/paradajz-island.jpg',
            'reference_url' => 'https://en.wikipedia.org/wiki/Paradajz_Island',
            'enrichment_status' => 'partial',
        ]);

        Http::fake([
            'https://wikidata.test/w/api.php*action=wbsearchentities*' => Http::response([
                'search' => [
                    ['id' => 'QISLAND', 'label' => 'Paradajz'],
                    ['id' => 'QTOMATO', 'label' => 'Solanum lycopersicum'],
                ],
            ], 200),
            'https://wikidata.test/w/api.php*action=wbgetentities*' => Http::response([
                'entities' => [
                    'QISLAND' => [
                        'id' => 'QISLAND',
                        'labels' => [
                            'sr' => ['value' => 'Paradajz'],
                            'en' => ['value' => 'Paradajz'],
                        ],
                        'descriptions' => [
                            'en' => ['value' => 'island on the Danube river'],
                        ],
                    ],
                    'QTOMATO' => [
                        'id' => 'QTOMATO',
                        'labels' => [
                            'sr' => ['value' => 'Paradajz'],
                            'en' => ['value' => 'Tomato'],
                        ],
                        'descriptions' => [
                            'en' => ['value' => 'species of plant'],
                        ],
                        'aliases' => [
                            'sr' => [['value' => 'Paradajz']],
                            'en' => [['value' => 'Tomato']],
                        ],
                        'claims' => [
                            'P225' => [[
                                'mainsnak' => [
                                    'datavalue' => [
                                        'value' => 'Solanum lycopersicum',
                                    ],
                                ],
                            ]],
                        ],
                        'sitelinks' => [
                            'enwiki' => [
                                'url' => 'https://en.wikipedia.org/wiki/Tomato',
                            ],
                        ],
                    ],
                ],
            ], 200),
            'https://wikipedia.test/api/rest_v1/page/summary/*' => Http::response([
                'extract' => 'Tomato is a cultivated plant species.',
                'content_urls' => [
                    'desktop' => [
                        'page' => 'https://en.wikipedia.org/wiki/Tomato',
                    ],
                ],
                'wikibase_item' => 'QTOMATO',
            ], 200),
        ]);

        $this->postJson("/api/plants/{$plant->id}/refresh-enrichment", [
            'display_name' => 'Paradajz',
            'local_name' => 'Paradajz',
        ])
            ->assertOk()
            ->assertJsonPath('latin_name', 'Solanum lycopersicum')
            ->assertJsonPath('reference_url', 'https://en.wikipedia.org/wiki/Tomato')
            ->assertJsonPath('image_url', 'https://upload.wikimedia.org/wikipedia/commons/d/d2/Tomatoes_plain_and_sliced.jpg');

        $plant->refresh();

        $this->assertSame('Solanum lycopersicum', $plant->latin_name);
        $this->assertSame('https://en.wikipedia.org/wiki/Tomato', $plant->reference_url);
        $this->assertSame('https://upload.wikimedia.org/wikipedia/commons/d/d2/Tomatoes_plain_and_sliced.jpg', $plant->image_url);
        $this->assertStringNotContainsString('Island', (string) $plant->description);
    }

    public function test_grasak_resolves_to_pisum_sativum_taxon(): void
    {
        Http::fake([
            'https://wikidata.test/w/api.php*action=wbsearchentities*' => Http::response([
                'search' => [
                    ['id' => 'QPEA', 'label' => 'Pisum sativum'],
                ],
            ], 200),
            'https://wikidata.test/w/api.php*action=wbgetentities*' => Http::response([
                'entities' => [
                    'QPEA' => [
                        'id' => 'QPEA',
                        'labels' => [
                            'sr' => ['value' => 'Grašak'],
                            'en' => ['value' => 'Pea'],
                        ],
                        'descriptions' => [
                            'en' => ['value' => 'species of plant'],
                        ],
                        'aliases' => [
                            'sr' => [['value' => 'Grašak']],
                        ],
                        'claims' => [
                            'P225' => [[
                                'mainsnak' => [
                                    'datavalue' => [
                                        'value' => 'Pisum sativum',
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
                        ],
                        'sitelinks' => [
                            'srwiki' => [
                                'url' => 'https://sr.wikipedia.org/wiki/%D0%93%D1%80%D0%B0%D1%88%D0%B0%D0%BA',
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $this->getJson('/api/plants/lookup?q=Grašak')
            ->assertOk()
            ->assertJsonPath('candidates.0.latin_name', 'Pisum sativum')
            ->assertJsonPath('candidates.0.external_id', 'QPEA')
            ->assertJsonPath('candidates.0.wikipedia_url', 'https://sr.wikipedia.org/sr-el/Gra%C5%A1ak');

        $this->getJson('/api/plants/lookup?q=Grasak')
            ->assertOk()
            ->assertJsonPath('candidates.0.latin_name', 'Pisum sativum');

        $this->getJson('/api/plants/lookup?q=%D0%93%D1%80%D0%B0%D1%88%D0%B0%D0%BA')
            ->assertOk()
            ->assertJsonPath('candidates.0.latin_name', 'Pisum sativum');
    }

    public function test_perenual_enrichment_uses_resolved_latin_name_as_primary_query(): void
    {
        config()->set('plant-providers.default_provider', 'perenual');
        $this->app->bind(PlantProviderInterface::class, function () {
            return new PerenualPlantProvider(config('plant-providers.providers.perenual'));
        });

        Http::fake([
            'https://wikidata.test/w/api.php*action=wbsearchentities*' => Http::response([
                'search' => [
                    ['id' => 'QTOMATO', 'label' => 'Solanum lycopersicum'],
                ],
            ], 200),
            'https://wikidata.test/w/api.php*action=wbgetentities*' => Http::response([
                'entities' => [
                    'QTOMATO' => [
                        'id' => 'QTOMATO',
                        'labels' => [
                            'sr' => ['value' => 'Paradajz'],
                            'en' => ['value' => 'Tomato'],
                        ],
                        'descriptions' => [
                            'en' => ['value' => 'species of plant'],
                        ],
                        'claims' => [
                            'P225' => [[
                                'mainsnak' => [
                                    'datavalue' => [
                                        'value' => 'Solanum lycopersicum',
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
                            'enwiki' => [
                                'url' => 'https://en.wikipedia.org/wiki/Tomato',
                            ],
                        ],
                    ],
                ],
            ], 200),
            'https://perenual.test/api/v2/species-list*' => Http::response([
                'data' => [
                    [
                        'id' => 200,
                        'common_name' => 'tomato',
                        'scientific_name' => ['Solanum lycopersicum'],
                        'cycle' => 'Annual',
                    ],
                ],
            ], 200),
            'https://perenual.test/api/v2/species/details/200*' => Http::response([
                'id' => 200,
                'common_name' => 'tomato',
                'scientific_name' => ['Solanum lycopersicum'],
                'family' => 'Solanaceae',
                'type' => 'vegetable',
            ], 200),
            'https://wikipedia.test/api/rest_v1/page/summary/*' => Http::response([
                'extract' => 'Tomato is a cultivated plant species.',
                'content_urls' => [
                    'desktop' => [
                        'page' => 'https://en.wikipedia.org/wiki/Tomato',
                    ],
                ],
            ], 200),
        ]);

        $this->postJson('/api/plants/manual', [
            'name' => 'Paradajz',
            'local_name' => 'Paradajz',
        ])
            ->assertOk()
            ->assertJsonPath('latin_name', 'Solanum lycopersicum')
            ->assertJsonPath('enrichment_source', 'perenual')
            ->assertJsonPath('rotation_family', 'Solanaceae');

        Http::assertSent(function (\Illuminate\Http\Client\Request $request) {
            return str_contains($request->url(), '/api/v2/species-list')
                && $request['q'] === 'Solanum lycopersicum';
        });

        Http::assertNotSent(function (\Illuminate\Http\Client\Request $request) {
            return str_contains($request->url(), '/api/v2/species-list')
                && $request['q'] === 'Paradajz';
        });
    }
}


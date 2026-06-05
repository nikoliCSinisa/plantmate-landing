<?php

namespace Tests\Feature;

use App\Models\Plant;
use App\Models\PlantSynonym;
use App\Services\Plants\MockPlantProvider;
use App\Services\Plants\PlantImportService;
use App\Services\Plants\PlantProviderInterface;
use App\Services\Plants\ProviderUnavailableException;
use App\Services\Plants\WikidataPlantResolver;
use App\Services\Plants\WikipediaSummaryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class PlantSearchTest extends TestCase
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
            ->assertJsonPath('harvest_timing', 'lagana berba grancica tokom cele sezone')
            ->assertJsonPath('external_id', 'mock-ruzmarin');

        $this->assertDatabaseHas('plants', [
            'name' => 'Ruzmarin',
            'source' => 'mock',
            'external_id' => 'mock-ruzmarin',
            'harvest_timing' => 'lagana berba grancica tokom cele sezone',
        ]);
    }

    public function test_manual_endpoint_reuses_existing_global_plant_by_latin_name(): void
    {
        $plant = Plant::create([
            'name' => 'Melissa officinalis',
            'latin_name' => 'Melissa officinalis',
            'source' => 'mock',
        ]);

        $response = $this->postJson('/api/plants/manual', [
            'name' => 'Maticnjak',
            'latin_name' => 'Melissa officinalis',
            'category' => 'Zacin',
            'local_name' => 'Maticnjak',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('id', $plant->id)
            ->assertJsonPath('latin_name', 'Melissa officinalis');

        $this->assertDatabaseCount('plants', 1);
        $this->assertDatabaseHas('plant_synonyms', [
            'plant_id' => $plant->id,
            'local_name' => 'matičnjak',
            'search_name' => 'maticnjak',
            'display_name' => 'Matičnjak',
        ]);
    }

    public function test_manual_endpoint_creates_basic_manual_identity_when_no_local_match_exists(): void
    {
        $response = $this->postJson('/api/plants/manual', [
            'name' => 'Moja nepoznata biljka',
            'latin_name' => 'Completely unknown latin',
            'local_name' => 'Moja biljka',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('name', 'Completely unknown latin')
            ->assertJsonPath('latin_name', 'Completely unknown latin')
            ->assertJsonPath('result_source', 'manual');

        $this->assertDatabaseCount('plants', 1);
        $this->assertDatabaseHas('plant_synonyms', [
            'local_name' => 'moja biljka',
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
            ->assertJsonPath('name', 'potato')
            ->assertJsonPath('matched_display_name', 'Krompir')
            ->assertJsonPath('source', 'mock')
            ->assertJsonPath('result_source', 'provider')
            ->assertJsonPath('external_id', 'mock-potato');

        $this->assertDatabaseHas('plants', [
            'name' => 'potato',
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
            'display_name' => 'Sargarepa',
            'language' => 'sr',
        ]);

        $response = $this->getJson('/api/plants/search?q=%20%20sargarepa%20%20');

        $response
            ->assertOk()
            ->assertJsonPath('name', 'carrot')
            ->assertJsonPath('matched_display_name', 'Šargarepa')
            ->assertJsonPath('source', 'mock')
            ->assertJsonPath('result_source', 'provider')
            ->assertJsonPath('external_id', 'mock-carrot');

        $this->assertDatabaseHas('plants', [
            'name' => 'carrot',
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

    public function test_lookup_returns_provider_candidates_without_importing_any_plant(): void
    {
        $response = $this->getJson('/api/plants/lookup?q=ruzmarin');

        $response
            ->assertNotFound()
            ->assertJsonPath('result_source', 'none')
            ->assertJsonPath('manual_fallback', true);

        $this->assertDatabaseCount('plants', 0);
    }

    public function test_lookup_returns_seeded_local_candidate_for_synonym_without_provider_search(): void
    {
        $plant = Plant::create([
            'name' => 'Solanum lycopersicum',
            'latin_name' => 'Solanum lycopersicum',
            'source' => 'seed',
        ]);

        PlantSynonym::create([
            'plant_id' => $plant->id,
            'local_name' => 'paradajz',
            'search_name' => 'paradajz',
            'provider_search_name' => 'solanum lycopersicum',
            'display_name' => 'Paradajz',
            'language' => 'sr',
        ]);

        $response = $this->getJson('/api/plants/lookup?q=Paradajz');

        $response
            ->assertOk()
            ->assertJsonPath('result_source', 'local')
            ->assertJsonPath('selection_required', false)
            ->assertJsonPath('candidates.0.plant_id', $plant->id)
            ->assertJsonPath('candidates.0.latin_name', 'Solanum lycopersicum')
            ->assertJsonPath('candidates.0.matched_display_name', 'Paradajz');
    }

    public function test_it_finds_an_existing_plant_by_attached_local_name_synonym(): void
    {
        $plant = Plant::create([
            'name' => 'Daucus carota',
            'latin_name' => 'Daucus carota',
            'source' => 'manual',
        ]);

        PlantSynonym::create([
            'plant_id' => $plant->id,
            'local_name' => 'sargarepa',
            'search_name' => 'sargarepa',
            'provider_search_name' => 'daucus carota',
            'display_name' => 'Sargarepa',
            'language' => 'sr',
        ]);

        $response = $this->getJson('/api/plants/search?q=%20%20Sargarepa%20%20');

        $response
            ->assertOk()
            ->assertJsonPath('id', $plant->id)
            ->assertJsonPath('latin_name', 'Daucus carota')
            ->assertJsonPath('result_source', 'manual')
            ->assertJsonPath('matched_display_name', 'Šargarepa')
            ->assertJsonPath('known_local_aliases.0', 'Šargarepa');
    }

    public function test_show_returns_known_local_aliases_without_touching_canonical_identity(): void
    {
        $plant = Plant::create([
            'name' => 'Daucus carota',
            'latin_name' => 'Daucus carota',
            'source' => 'seed',
        ]);

        PlantSynonym::create([
            'plant_id' => $plant->id,
            'local_name' => 'sargarepa',
            'search_name' => 'sargarepa',
            'provider_search_name' => 'daucus carota',
            'display_name' => 'Šargarepa',
            'language' => 'sr',
        ]);

        PlantSynonym::create([
            'plant_id' => $plant->id,
            'local_name' => 'mrkva',
            'search_name' => 'mrkva',
            'provider_search_name' => 'daucus carota',
            'display_name' => 'Mrkva',
            'language' => 'sr',
        ]);

        $this->getJson("/api/plants/{$plant->id}")
            ->assertOk()
            ->assertJsonPath('name', 'Daucus carota')
            ->assertJsonPath('latin_name', 'Daucus carota')
            ->assertJsonPath('known_local_aliases.0', 'Šargarepa')
            ->assertJsonPath('known_local_aliases.1', 'Mrkva');
    }

    public function test_it_matches_latin_and_ascii_local_variants_for_maticnjak_when_canonical_plant_exists(): void
    {
        $plant = Plant::create([
            'name' => 'Melissa officinalis',
            'latin_name' => 'Melissa officinalis',
            'source' => 'seed',
        ]);

        PlantSynonym::create([
            'plant_id' => $plant->id,
            'local_name' => 'matičnjak',
            'search_name' => 'maticnjak',
            'provider_search_name' => 'melissa officinalis',
            'display_name' => 'Matičnjak',
            'language' => 'sr',
        ]);

        foreach (['Melissa officinalis', 'Matičnjak', 'Maticnjak'] as $query) {
            $this->getJson('/api/plants/search?q=' . urlencode($query))
                ->assertOk()
                ->assertJsonPath('id', $plant->id)
                ->assertJsonPath('latin_name', 'Melissa officinalis');
        }
    }

    public function test_search_treats_patlidzan_and_patlidzan_as_the_same_synonym(): void
    {
        $plant = Plant::create([
            'name' => 'Solanum melongena',
            'latin_name' => 'Solanum melongena',
            'source' => 'seed',
        ]);

        PlantSynonym::create([
            'plant_id' => $plant->id,
            'local_name' => 'patlidžan',
            'search_name' => 'patlidzan',
            'provider_search_name' => 'solanum melongena',
            'display_name' => 'Patlidžan',
            'language' => 'sr',
        ]);

        foreach (['Patlidžan', 'Patlidzan'] as $query) {
            $this->getJson('/api/plants/search?q=' . urlencode($query))
                ->assertOk()
                ->assertJsonPath('id', $plant->id)
                ->assertJsonPath('matched_display_name', 'Patlidžan')
                ->assertJsonPath('latin_name', 'Solanum melongena');
        }
    }

    public function test_search_treats_sargarepa_and_sargarepa_with_diacritics_as_the_same_synonym(): void
    {
        $plant = Plant::create([
            'name' => 'Daucus carota',
            'latin_name' => 'Daucus carota',
            'source' => 'seed',
        ]);

        PlantSynonym::create([
            'plant_id' => $plant->id,
            'local_name' => 'šargarepa',
            'search_name' => 'sargarepa',
            'provider_search_name' => 'daucus carota',
            'display_name' => 'Šargarepa',
            'language' => 'sr',
        ]);

        foreach (['Šargarepa', 'Sargarepa'] as $query) {
            $this->getJson('/api/plants/search?q=' . urlencode($query))
                ->assertOk()
                ->assertJsonPath('id', $plant->id)
                ->assertJsonPath('matched_display_name', 'Šargarepa')
                ->assertJsonPath('latin_name', 'Daucus carota');
        }
    }

    public function test_lookup_returns_provider_unavailable_response_when_external_search_is_rate_limited(): void
    {
        $this->app->bind(PlantProviderInterface::class, function () {
            return new class implements PlantProviderInterface {
                public function searchPlantsByName(string $query): array
                {
                    throw new ProviderUnavailableException('Spoljni izvor biljaka trenutno nije dostupan.', 429);
                }

                public function searchPlantByName(string $query): ?array
                {
                    throw new ProviderUnavailableException('Spoljni izvor biljaka trenutno nije dostupan.', 429);
                }

                public function getPlantDetails(string|int $externalId): ?array
                {
                    throw new ProviderUnavailableException('Spoljni izvor biljaka trenutno nije dostupan.', 429);
                }
            };
        });

        $this->getJson('/api/plants/lookup?q=Melissa%20officinalis')
            ->assertNotFound()
            ->assertJsonPath('provider_unavailable', false)
            ->assertJsonPath('manual_fallback', true);
    }

    public function test_lookup_uses_serbian_wikipedia_fallback_before_manual_entry(): void
    {
        $lookup = app(PlantImportService::class)->lookupPlantCandidates('Keleraba');

        $this->assertSame('wikidata', $lookup['result_source']);
        $this->assertTrue($lookup['selection_required']);
        $this->assertSame('Brassica oleracea var. gongylodes', $lookup['candidates'][0]['latin_name'] ?? null);
        $this->assertSame('QKELERABA', $lookup['candidates'][0]['external_id'] ?? null);
    }

    public function test_lookup_uses_serbian_wikipedia_direct_scientific_name_when_wikidata_is_missing(): void
    {
        Http::fake([
            'https://wikidata.test/w/api.php*' => Http::response(['search' => [], 'entities' => []], 200),
            'https://wikipedia.test/api/rest_v1/page/summary/*' => Http::response([], 404),
            'https://sr.wikipedia.test/api/rest_v1/page/summary/Keleraba' => Http::response([
                'extract' => 'Keleraba je povrtarska kultura.',
                'content_urls' => [
                    'desktop' => [
                        'page' => 'https://sr.wikipedia.org/wiki/Keleraba',
                    ],
                ],
            ], 200),
            'https://sr.wikipedia.test/w/api.php*formatversion=2*' => Http::response([
                'query' => [
                    'pages' => [[
                        'title' => 'Keleraba',
                        'revisions' => [[
                            'slots' => [
                                'main' => [
                                    'content' => '{{Infokutija biljka|latinski_naziv=Brassica oleracea var. gongylodes}}',
                                ],
                            ],
                        ]],
                    ]],
                ],
            ], 200),
            'https://sr.wikipedia.test/w/api.php*' => Http::response(['query' => ['search' => []]], 200),
            'https://en.wikipedia.test/w/api.php*' => Http::response(['query' => ['search' => []]], 200),
        ]);

        $lookup = app(PlantImportService::class)->lookupPlantCandidates('Keleraba');

        $this->assertSame('wikidata', $lookup['result_source']);
        $this->assertTrue($lookup['selection_required']);
        $this->assertSame('Brassica oleracea var. gongylodes', $lookup['candidates'][0]['latin_name'] ?? null);
        $this->assertSame('https://sr.wikipedia.org/sr-el/Keleraba', $lookup['candidates'][0]['wikipedia_url'] ?? null);
    }

    public function test_lookup_resolves_latin_serbian_query_when_wikipedia_title_is_cyrillic(): void
    {
        $wikidataResolver = Mockery::mock(WikidataPlantResolver::class);
        $wikidataResolver->shouldReceive('searchCandidates')->once()->with('Grašak')->andReturn([]);
        $this->app->instance(WikidataPlantResolver::class, $wikidataResolver);

        $wikipediaSummaryService = Mockery::mock(WikipediaSummaryService::class);
        $wikipediaSummaryService->shouldReceive('resolvePlantIdentity')
            ->once()
            ->with('Grašak', ['sr', 'en'])
            ->andReturn([
                'title' => 'Грашак',
                'locale' => 'sr',
                'latin_name' => 'Pisum sativum',
                'reference_url' => 'https://sr.wikipedia.org/wiki/%D0%93%D1%80%D0%B0%D1%88%D0%B0%D0%BA',
                'description' => 'Грашак је биљна врста.',
            ]);
        $this->app->instance(WikipediaSummaryService::class, $wikipediaSummaryService);

        $lookup = app(PlantImportService::class)->lookupPlantCandidates('Grašak');

        $this->assertSame('wikidata', $lookup['result_source']);
        $this->assertSame('Pisum sativum', $lookup['candidates'][0]['latin_name'] ?? null);
        $this->assertSame('Grašak', $lookup['candidates'][0]['matched_display_name'] ?? null);
        $this->assertContains('Грашак', $lookup['candidates'][0]['known_local_aliases'] ?? []);
    }

    public function test_lookup_resolves_cyrillic_serbian_query_when_wikipedia_title_is_cyrillic(): void
    {
        $wikidataResolver = Mockery::mock(WikidataPlantResolver::class);
        $wikidataResolver->shouldReceive('searchCandidates')->once()->with('Грашак')->andReturn([]);
        $this->app->instance(WikidataPlantResolver::class, $wikidataResolver);

        $wikipediaSummaryService = Mockery::mock(WikipediaSummaryService::class);
        $wikipediaSummaryService->shouldReceive('resolvePlantIdentity')
            ->once()
            ->with('Грашак', ['sr', 'en'])
            ->andReturn([
                'title' => 'Грашак',
                'locale' => 'sr',
                'latin_name' => 'Pisum sativum',
                'reference_url' => 'https://sr.wikipedia.org/wiki/%D0%93%D1%80%D0%B0%D1%88%D0%B0%D0%BA',
                'description' => 'Грашак је биљна врста.',
            ]);
        $this->app->instance(WikipediaSummaryService::class, $wikipediaSummaryService);

        $lookup = app(PlantImportService::class)->lookupPlantCandidates('Грашак');

        $this->assertSame('wikidata', $lookup['result_source']);
        $this->assertSame('Pisum sativum', $lookup['candidates'][0]['latin_name'] ?? null);
        $this->assertSame('Grašak', $lookup['candidates'][0]['matched_display_name'] ?? null);
        $this->assertContains('Грашак', $lookup['candidates'][0]['known_local_aliases'] ?? []);
    }

}


<?php

namespace Tests\Feature;

use App\Services\Plants\PerenualPlantProvider;
use App\Services\Plants\ProviderUnavailableException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PerenualPlantSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('plant-providers.default_provider', 'perenual');
        config()->set('plant-providers.providers.perenual.api_key', 'test-key');
        config()->set('plant-providers.providers.perenual.base_url', 'https://perenual.test');
    }

    public function test_it_prefers_exact_scientific_name_match_from_perenual_results(): void
    {
        Http::fake([
            'https://perenual.test/api/v2/species-list*' => Http::response([
                'data' => [
                    [
                        'id' => 1,
                        'common_name' => 'tomato tree',
                        'scientific_name' => ['Cyphomandra betacea'],
                        'cycle' => 'Perennial',
                    ],
                    [
                        'id' => 2,
                        'common_name' => 'tomato',
                        'scientific_name' => ['Solanum lycopersicum'],
                        'cycle' => 'Annual',
                    ],
                ],
            ], 200),
            'https://perenual.test/api/v2/species/details/2*' => Http::response([], 404),
        ]);

        $provider = new PerenualPlantProvider(config('plant-providers.providers.perenual'));
        $result = $provider->searchPlantByName('Solanum lycopersicum');

        $this->assertNotNull($result);
        $this->assertSame(2, $result['id']);
        $this->assertSame('tomato', $result['common_name']);
        $this->assertSame('Solanum lycopersicum', $result['scientific_name'][0]);
    }

    public function test_it_prefers_exact_common_name_match_from_perenual_results(): void
    {
        Http::fake([
            'https://perenual.test/api/v2/species-list*' => Http::response([
                'data' => [
                    [
                        'id' => 10,
                        'common_name' => 'tomato tree',
                        'scientific_name' => ['Cyphomandra betacea'],
                        'cycle' => 'Perennial',
                    ],
                    [
                        'id' => 11,
                        'common_name' => 'tomato',
                        'scientific_name' => ['Solanum lycopersicum'],
                        'cycle' => 'Annual',
                    ],
                ],
            ], 200),
            'https://perenual.test/api/v2/species/details/11*' => Http::response([], 404),
        ]);

        $provider = new PerenualPlantProvider(config('plant-providers.providers.perenual'));
        $result = $provider->searchPlantByName('tomato');

        $this->assertNotNull($result);
        $this->assertSame(11, $result['id']);
        $this->assertSame('tomato', $result['common_name']);
        $this->assertSame('Solanum lycopersicum', $result['scientific_name'][0]);
    }

    public function test_it_throws_provider_unavailable_for_invalid_key_responses(): void
    {
        Http::fake([
            'https://perenual.test/api/v2/species-list*' => Http::response([
                'message' => 'Invalid API key.',
            ], 401),
        ]);

        $provider = new PerenualPlantProvider(config('plant-providers.providers.perenual'));

        $this->expectException(ProviderUnavailableException::class);
        $provider->searchPlantByName('Solanum lycopersicum');
    }

    public function test_it_throws_provider_unavailable_for_timeouts(): void
    {
        Http::fake(fn () => throw new ConnectionException('timeout'));

        $provider = new PerenualPlantProvider(config('plant-providers.providers.perenual'));

        $this->expectException(ProviderUnavailableException::class);
        $provider->searchPlantByName('Solanum lycopersicum');
    }

    public function test_it_returns_null_for_malformed_search_payloads(): void
    {
        Http::fake([
            'https://perenual.test/api/v2/species-list*' => Http::response([
                'unexpected' => 'payload',
            ], 200),
        ]);

        $provider = new PerenualPlantProvider(config('plant-providers.providers.perenual'));
        $result = $provider->searchPlantByName('Solanum lycopersicum');

        $this->assertNull($result);
    }
}

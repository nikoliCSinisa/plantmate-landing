<?php

namespace Tests\Feature;

use App\Models\Garden;
use App\Models\Plant;
use App\Models\User;
use App\Services\Plants\PlantProviderInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class PublicPlantWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_lookup_only_uses_local_plantmate_database(): void
    {
        $provider = Mockery::mock(PlantProviderInterface::class);
        $provider->shouldNotReceive('searchPlantByName');
        $provider->shouldNotReceive('searchPlantsByName');
        $provider->shouldNotReceive('getPlantDetails');
        $this->app->instance(PlantProviderInterface::class, $provider);

        Plant::create([
            'name' => 'Kupus',
            'latin_name' => 'Brassica oleracea var. capitata',
            'validation_status' => 'verified',
        ]);

        $this->getJson('/api/plants/lookup?q=kupus')
            ->assertOk()
            ->assertJsonPath('result_source', 'local')
            ->assertJsonPath('candidates.0.plant_id', 1);

        $this->getJson('/api/plants/lookup?q=nepostojeca-biljka')
            ->assertStatus(404)
            ->assertJsonPath('manual_fallback', true);
    }

    public function test_public_manual_creation_stays_pending_even_with_latin_name(): void
    {
        $response = $this->postJson('/api/plants/manual', [
            'name' => 'Kelj',
            'latin_name' => 'Brassica oleracea var. sabauda',
            'local_name' => 'Kelj',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('validation_status', 'pending')
            ->assertJsonPath('description', null)
            ->assertJsonPath('image_url', null);

        $this->assertDatabaseHas('plants', [
            'name' => 'Kelj',
            'latin_name' => 'Brassica oleracea var. sabauda',
            'validation_status' => 'pending',
            'source' => 'manual',
            'submitted_by_user' => true,
        ]);
    }

    public function test_manual_library_add_creates_pending_suggestion_without_external_enrichment(): void
    {
        $provider = Mockery::mock(PlantProviderInterface::class);
        $provider->shouldNotReceive('searchPlantByName');
        $provider->shouldNotReceive('searchPlantsByName');
        $provider->shouldNotReceive('getPlantDetails');
        $this->app->instance(PlantProviderInterface::class, $provider);

        $user = User::factory()->create();
        $garden = Garden::create([
            'name' => 'Moja basta',
            'owner_email' => $user->email,
        ]);

        $this->postJson('/api/garden-plant-library', [
            'garden_id' => $garden->id,
            'plant_name' => 'Ljuta paprika',
            'latin_name' => 'Capsicum frutescens',
            'local_name' => 'Ljuta paprika',
            'manual_entry' => true,
        ])
            ->assertStatus(201)
            ->assertJsonPath('plant.validation_status', 'pending')
            ->assertJsonPath('plant.description', null)
            ->assertJsonPath('message', 'Biljka je dodata kao pending predlog i čeka admin proveru.');

        $this->assertDatabaseHas('plants', [
            'name' => 'Ljuta paprika',
            'validation_status' => 'pending',
            'submitted_by_user' => true,
            'submitted_by_user_id' => $user->id,
            'submitted_from_garden_id' => $garden->id,
        ]);
    }
}

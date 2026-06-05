<?php

namespace Tests\Feature;

use App\Models\Garden;
use App\Models\Plant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AdminPlantReviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('app.key', 'base64:7xA0fd0zIT7ifD6DqhzQJxvQ6zS7cShypHbOWcZH/As=');
    }

    public function test_admin_can_login_with_env_credentials(): void
    {
        config()->set('app.env', 'testing');
        putenv('ADMIN_EMAIL=admin@plantmate.local');
        putenv('ADMIN_PASSWORD=secret-admin');
        putenv('ADMIN_NAME=PlantMate Admin');

        $this->postJson('/api/admin/login', [
            'email' => 'admin@plantmate.local',
            'password' => 'secret-admin',
        ])
            ->assertOk()
            ->assertJsonPath('admin.email', 'admin@plantmate.local')
            ->assertJsonStructure(['token']);
    }

    public function test_review_queue_requires_admin_token_ability(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('basic-token', ['notes'])->plainTextToken;

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/admin/plants/review')
            ->assertForbidden();
    }

    public function test_admin_can_update_plant_review_data(): void
    {
        $plant = Plant::create([
            'name' => 'Kupus',
            'validation_status' => 'pending',
        ]);

        $user = User::factory()->create();
        $token = $user->createToken('plantmate-admin', ['plant-admin'])->plainTextToken;

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->patchJson("/api/admin/plants/{$plant->id}", [
                'latin_name' => 'Brassica oleracea var. capitata',
                'image_url' => 'https://images.test/kupus.jpg',
                'validation_status' => 'verified',
                'is_duplicate' => false,
                'aliases' => [
                    [
                        'locale' => 'sr',
                        'alias' => 'Kupus',
                        'source' => 'admin',
                    ],
                    [
                        'locale' => 'en',
                        'alias' => 'Cabbage',
                        'source' => 'admin',
                    ],
                ],
                'translations' => [
                    [
                        'locale' => 'sr',
                        'name' => 'Kupus',
                    ],
                    [
                        'locale' => 'hr',
                        'name' => 'Kupus',
                    ],
                    [
                        'locale' => 'en',
                        'name' => 'Cabbage',
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('latin_name', 'Brassica oleracea var. capitata')
            ->assertJsonPath('validation_status', 'verified');

        $this->assertDatabaseHas('plants', [
            'id' => $plant->id,
            'latin_name' => 'Brassica oleracea var. capitata',
            'validation_status' => 'verified',
        ]);

        $this->assertDatabaseHas('plant_aliases', [
            'plant_id' => $plant->id,
            'locale' => 'en',
            'alias' => 'Cabbage',
        ]);

        $this->assertDatabaseHas('plant_translations', [
            'plant_id' => $plant->id,
            'locale' => 'en',
            'name' => 'Cabbage',
        ]);
    }

    public function test_admin_cannot_mark_duplicate_without_canonical_target(): void
    {
        $plant = Plant::create([
            'name' => 'Kupus',
            'validation_status' => 'pending',
        ]);

        $user = User::factory()->create();
        $token = $user->createToken('plantmate-admin', ['plant-admin'])->plainTextToken;

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->patchJson("/api/admin/plants/{$plant->id}", [
                'latin_name' => null,
                'image_url' => null,
                'validation_status' => 'needs_review',
                'is_duplicate' => true,
                'aliases' => [],
                'translations' => [],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['duplicate_of_plant_id'])
            ->assertJsonPath(
                'errors.duplicate_of_plant_id.0',
                'Izaberi glavnu biljku na koju ovaj duplikat pokazuje.',
            );
    }

    public function test_admin_cannot_mark_plant_as_duplicate_of_itself(): void
    {
        $plant = Plant::create([
            'name' => 'Kupus',
            'validation_status' => 'pending',
        ]);

        $user = User::factory()->create();
        $token = $user->createToken('plantmate-admin', ['plant-admin'])->plainTextToken;

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->patchJson("/api/admin/plants/{$plant->id}", [
                'latin_name' => null,
                'image_url' => null,
                'validation_status' => 'needs_review',
                'is_duplicate' => true,
                'duplicate_of_plant_id' => $plant->id,
                'aliases' => [],
                'translations' => [],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['duplicate_of_plant_id'])
            ->assertJsonPath(
                'errors.duplicate_of_plant_id.0',
                'Duplikat ne može pokazivati na istu biljku.',
            );
    }

    public function test_admin_can_link_duplicate_to_canonical_plant(): void
    {
        $canonicalPlant = Plant::create([
            'name' => 'Kupus',
            'latin_name' => 'Brassica oleracea',
            'validation_status' => 'verified',
        ]);

        $duplicatePlant = Plant::create([
            'name' => 'Kupus duplikat',
            'validation_status' => 'needs_review',
        ]);

        $user = User::factory()->create();
        $token = $user->createToken('plantmate-admin', ['plant-admin'])->plainTextToken;

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->patchJson("/api/admin/plants/{$duplicatePlant->id}", [
                'latin_name' => null,
                'image_url' => null,
                'validation_status' => 'needs_review',
                'is_duplicate' => true,
                'duplicate_of_plant_id' => $canonicalPlant->id,
                'aliases' => [],
                'translations' => [],
            ])
            ->assertOk()
            ->assertJsonPath('is_duplicate', true)
            ->assertJsonPath('duplicate_of_plant_id', $canonicalPlant->id)
            ->assertJsonPath('duplicate_of_plant.id', $canonicalPlant->id)
            ->assertJsonPath('duplicate_of_plant.name', 'Kupus');

        $this->assertDatabaseHas('plants', [
            'id' => $duplicatePlant->id,
            'is_duplicate' => true,
            'duplicate_of_plant_id' => $canonicalPlant->id,
        ]);
    }

    public function test_admin_lookup_excludes_current_plant_and_returns_local_candidates(): void
    {
        $excludedPlant = Plant::create([
            'name' => 'Kupus',
            'latin_name' => 'Brassica oleracea',
            'validation_status' => 'verified',
        ]);

        $matchingPlant = Plant::create([
            'name' => 'Kupus glavni',
            'latin_name' => 'Brassica oleracea var. capitata',
            'validation_status' => 'verified',
        ]);

        $user = User::factory()->create();
        $token = $user->createToken('plantmate-admin', ['plant-admin'])->plainTextToken;

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/admin/plants/lookup?q=kupus&exclude_id=' . $excludedPlant->id)
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $matchingPlant->id);
    }

    public function test_admin_can_fetch_auto_source_suggestions_without_saving_changes(): void
    {
        config()->set('services.wikidata.base_url', 'https://wikidata.test/w/api.php');
        config()->set('services.wikipedia.summary_base_url', 'https://wikipedia.test/api/rest_v1/page/summary');
        config()->set('services.wikipedia.sr_summary_base_url', 'https://wikipedia.test/sr/api/rest_v1/page/summary');
        config()->set('plant-providers.providers.perenual.base_url', 'https://perenual.test');
        config()->set('plant-providers.providers.perenual.api_key', 'test-key');

        $plant = Plant::create([
            'name' => 'Paradajz',
            'validation_status' => 'pending',
        ]);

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
                        'aliases' => [
                            'sr' => [['value' => 'Rajčica']],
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
            'https://wikipedia.test/sr/api/rest_v1/page/summary/*' => Http::response([
                'extract' => 'Paradajz je toploljubiva kultura za sunčane položaje.',
                'originalimage' => [
                    'source' => 'https://images.test/tomato.jpg',
                ],
                'content_urls' => [
                    'desktop' => [
                        'page' => 'https://sr.wikipedia.org/wiki/Paradajz',
                    ],
                ],
                'wikibase_item' => 'QTOMATO',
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
            'https://perenual.test/api/v2/species-list*' => Http::response([
                'data' => [[
                    'id' => 123,
                    'common_name' => 'Tomato',
                    'scientific_name' => ['Solanum lycopersicum'],
                ]],
            ], 200),
            'https://perenual.test/api/v2/species/details/123*' => Http::response([
                'id' => 123,
                'common_name' => 'Tomato',
                'scientific_name' => ['Solanum lycopersicum'],
                'type' => 'vegetable',
                'sunlight' => ['full sun'],
                'watering' => 'average',
                'soil' => ['loose, fertile soil'],
                'common_pests' => ['aphids'],
                'common_diseases' => ['blight'],
                'fertilization_notes' => 'Feed lightly during flowering.',
                'care_notes' => 'Needs staking and steady watering.',
                'companion_good' => ['Basil'],
                'companion_bad' => ['Potato'],
                'harvest_timing' => '80-100 days',
            ], 200),
        ]);

        $user = User::factory()->create();
        $token = $user->createToken('plantmate-admin', ['plant-admin'])->plainTextToken;

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson("/api/admin/plants/{$plant->id}/suggestions", [
                'source' => 'auto',
                'draft' => [
                    'name' => 'Paradajz',
                    'latin_name' => 'Solanum lycopersicum',
                ],
            ])
            ->assertOk()
            ->assertJsonPath('fields.latin_name', 'Solanum lycopersicum')
            ->assertJsonPath('fields.description', 'Paradajz je toploljubiva kultura za sunčane položaje.')
            ->assertJsonPath('fields.image_url', 'https://images.test/tomato.jpg')
            ->assertJsonPath('fields.sun_needs', 'full sun')
            ->assertJsonPath('fields.sun_level', 5)
            ->assertJsonPath('fields.fertilization_notes', 'Feed lightly during flowering.')
            ->assertJsonPath('field_sources.description', 'wikidata_wikipedia')
            ->assertJsonPath('field_sources.sun_needs', 'perenual');

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson("/api/admin/plants/{$plant->id}/suggestions", [
                'source' => 'perenual',
                'draft' => [
                    'name' => 'Paradajz',
                    'latin_name' => 'Solanum lycopersicum',
                ],
            ])
            ->assertOk()
            ->assertJsonPath('fields.sun_needs', 'full sun')
            ->assertJsonPath('fields.sun_level', 5)
            ->assertJsonPath('fields.water_needs', 'average')
            ->assertJsonPath('fields.water_level', 3)
            ->assertJsonPath('fields.soil_preference', 'loose, fertile soil')
            ->assertJsonPath('fields.soil_level', 5)
            ->assertJsonPath('fields.common_pests.0', 'aphids')
            ->assertJsonPath('fields.common_diseases.0', 'blight')
            ->assertJsonPath('fields.companion_good.0', 'Basil')
            ->assertJsonPath('fields.companion_bad.0', 'Potato')
            ->assertJsonPath('fields.fertilization_notes', 'Feed lightly during flowering.')
            ->assertJsonPath('fields.care_notes', 'Needs staking and steady watering.')
            ->assertJsonPath('fields.harvest_timing', '80-100 days');

        $this->assertDatabaseMissing('plants', [
            'id' => $plant->id,
            'description' => 'Paradajz je toploljubiva kultura za sunčane položaje.',
        ]);
    }

    public function test_admin_gets_clear_message_when_selected_source_has_no_suggestions(): void
    {
        config()->set('plant-providers.providers.perenual.base_url', 'https://perenual.test');
        config()->set('plant-providers.providers.perenual.api_key', 'test-key');

        $plant = Plant::create([
            'name' => 'Nepoznata biljka',
            'validation_status' => 'pending',
        ]);

        Http::fake([
            'https://perenual.test/api/v2/species-list*' => Http::response([
                'data' => [],
            ], 200),
        ]);

        $user = User::factory()->create();
        $token = $user->createToken('plantmate-admin', ['plant-admin'])->plainTextToken;

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson("/api/admin/plants/{$plant->id}/suggestions", [
                'source' => 'perenual',
                'draft' => [
                    'name' => 'Nepoznata biljka',
                ],
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Nema dostupnih predloga iz izabranog izvora.')
            ->assertJsonPath('fields', []);
    }

    public function test_review_queue_can_filter_by_pending_status(): void
    {
        $pendingPlant = Plant::create([
            'name' => 'Paradajz',
            'validation_status' => 'pending',
        ]);

        Plant::create([
            'name' => 'Bosiljak',
            'validation_status' => 'verified',
        ]);

        $user = User::factory()->create();
        $token = $user->createToken('plantmate-admin', ['plant-admin'])->plainTextToken;

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/admin/plants/review?filter=pending')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $pendingPlant->id);
    }

    public function test_review_queue_can_filter_by_missing_latin_name_and_search_together(): void
    {
        $matchingPlant = Plant::create([
            'name' => 'Tikvica',
            'validation_status' => 'verified',
            'latin_name' => null,
        ]);

        Plant::create([
            'name' => 'Paprika',
            'validation_status' => 'verified',
            'latin_name' => null,
        ]);

        Plant::create([
            'name' => 'Krastavac',
            'validation_status' => 'verified',
            'latin_name' => 'Cucumis sativus',
        ]);

        $user = User::factory()->create();
        $token = $user->createToken('plantmate-admin', ['plant-admin'])->plainTextToken;

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/admin/plants/review?filter=missing_latin_name&search=tik')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $matchingPlant->id);
    }

    public function test_review_queue_can_filter_by_missing_image(): void
    {
        $plantWithoutImage = Plant::create([
            'name' => 'Luk',
            'validation_status' => 'verified',
            'image_url' => null,
        ]);

        Plant::create([
            'name' => 'Beli luk',
            'validation_status' => 'verified',
            'image_url' => 'https://images.test/beli-luk.jpg',
        ]);

        $user = User::factory()->create();
        $token = $user->createToken('plantmate-admin', ['plant-admin'])->plainTextToken;

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/admin/plants/review?filter=missing_image')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $plantWithoutImage->id);
    }

    public function test_review_queue_can_filter_by_possible_duplicates(): void
    {
        $firstDuplicate = Plant::create([
            'name' => 'Kupus',
            'latin_name' => 'Brassica oleracea',
            'validation_status' => 'verified',
        ]);

        $secondDuplicate = Plant::create([
            'name' => 'Kupus 2',
            'latin_name' => 'Brassica oleracea',
            'validation_status' => 'verified',
        ]);

        Plant::create([
            'name' => 'Neven',
            'latin_name' => 'Calendula officinalis',
            'validation_status' => 'verified',
        ]);

        $user = User::factory()->create();
        $token = $user->createToken('plantmate-admin', ['plant-admin'])->plainTextToken;

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/admin/plants/review?filter=possible_duplicates')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment(['id' => $firstDuplicate->id])
            ->assertJsonFragment(['id' => $secondDuplicate->id]);
    }

    public function test_review_queue_can_filter_by_verified_status(): void
    {
        $verifiedPlant = Plant::create([
            'name' => 'Sargarepa',
            'validation_status' => 'verified',
        ]);

        Plant::create([
            'name' => 'Rotkvica',
            'validation_status' => 'pending',
        ]);

        $user = User::factory()->create();
        $token = $user->createToken('plantmate-admin', ['plant-admin'])->plainTextToken;

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/admin/plants/review?filter=verified')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $verifiedPlant->id);
    }

    public function test_review_queue_can_filter_by_user_submitted_and_prioritizes_pending_user_suggestions(): void
    {
        $submittedByUser = User::factory()->create();
        $submittedFromGarden = Garden::create([
            'name' => 'Predlozi korisnika',
            'owner_email' => $submittedByUser->email,
        ]);

        $userSubmittedPlant = Plant::create([
            'name' => 'Nova kultura',
            'validation_status' => 'pending',
            'submitted_by_user' => true,
            'submitted_by_user_id' => $submittedByUser->id,
            'submitted_from_garden_id' => $submittedFromGarden->id,
            'submitted_at' => now(),
        ]);

        Plant::create([
            'name' => 'Obicna pending biljka',
            'validation_status' => 'pending',
            'submitted_by_user' => false,
        ]);

        $needsReviewSubmittedPlant = Plant::create([
            'name' => 'Drugi korisnicki predlog',
            'validation_status' => 'needs_review',
            'submitted_by_user' => true,
            'submitted_at' => now(),
        ]);

        $verifiedPlant = Plant::create([
            'name' => 'Verified biljka',
            'validation_status' => 'verified',
            'submitted_by_user' => true,
            'submitted_at' => now(),
        ]);

        $user = User::factory()->create();
        $token = $user->createToken('plantmate-admin', ['plant-admin'])->plainTextToken;

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/admin/plants/review?filter=user_submitted')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $needsReviewSubmittedPlant->id)
            ->assertJsonPath('data.0.submitted_by_user', true)
            ->assertJsonPath('data.1.id', $userSubmittedPlant->id)
            ->assertJsonMissing(['id' => $verifiedPlant->id]);
    }

    public function test_dashboard_counts_only_pending_user_submitted_plants_in_dedicated_stat(): void
    {
        Plant::create([
            'name' => 'Predlog 1',
            'validation_status' => 'pending',
            'submitted_by_user' => true,
            'submitted_at' => now(),
        ]);

        Plant::create([
            'name' => 'Predlog 2',
            'validation_status' => 'needs_review',
            'submitted_by_user' => true,
            'submitted_at' => now(),
        ]);

        Plant::create([
            'name' => 'Verified predlog',
            'validation_status' => 'verified',
            'submitted_by_user' => true,
            'submitted_at' => now(),
        ]);

        Plant::create([
            'name' => 'Obicna biljka',
            'validation_status' => 'pending',
            'submitted_by_user' => false,
        ]);

        $user = User::factory()->create();
        $token = $user->createToken('plantmate-admin', ['plant-admin'])->plainTextToken;

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('user_submitted_plants', 2);
    }

    public function test_duplicate_groups_endpoint_returns_grouped_candidates(): void
    {
        $firstPlant = Plant::create([
            'name' => 'Kupus',
            'latin_name' => 'Brassica oleracea',
            'validation_status' => 'verified',
        ]);

        $secondPlant = Plant::create([
            'name' => 'Kupus 2',
            'latin_name' => 'Brassica oleracea',
            'validation_status' => 'verified',
        ]);

        $user = User::factory()->create();
        $token = $user->createToken('plantmate-admin', ['plant-admin'])->plainTextToken;

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/admin/plants/duplicates')
            ->assertOk()
            ->assertJsonPath('0.size', 2)
            ->assertJsonPath('0.plant_ids.0', $firstPlant->id)
            ->assertJsonPath('0.plant_ids.1', $secondPlant->id);
    }

    public function test_admin_can_ignore_false_positive_duplicate_group(): void
    {
        $firstPlant = Plant::create([
            'name' => 'Paprika',
            'latin_name' => 'Capsicum annuum',
            'validation_status' => 'verified',
        ]);

        $secondPlant = Plant::create([
            'name' => 'Ljuta paprika',
            'latin_name' => 'Capsicum annuum',
            'validation_status' => 'verified',
        ]);

        $user = User::factory()->create();
        $token = $user->createToken('plantmate-admin', ['plant-admin'])->plainTextToken;

        $groupKey = (string) $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/admin/plants/duplicates')
            ->assertOk()
            ->assertJsonCount(1)
            ->json('0.group_key');

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('possible_duplicates', 1);

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson("/api/admin/plants/duplicates/{$groupKey}/ignore")
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/admin/plants/duplicates')
            ->assertOk()
            ->assertJsonCount(0);

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('possible_duplicates', 0);

        $this->assertDatabaseHas('ignored_duplicate_groups', [
            'group_key' => $groupKey,
        ]);
    }

    public function test_merge_duplicates_blocks_conflicting_latin_name_values(): void
    {
        $primaryPlant = Plant::create([
            'name' => 'Kupus',
            'latin_name' => 'Brassica oleracea',
            'validation_status' => 'verified',
        ]);

        $secondaryPlant = Plant::create([
            'name' => 'Kupus',
            'latin_name' => 'Brassica rapa',
            'validation_status' => 'verified',
        ]);

        $user = User::factory()->create();
        $token = $user->createToken('plantmate-admin', ['plant-admin'])->plainTextToken;

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/admin/plants/duplicates/merge', [
                'selected_ids' => [$primaryPlant->id, $secondaryPlant->id],
                'primary_plant_id' => $primaryPlant->id,
            ])
            ->assertStatus(422)
            ->assertJsonPath(
                'errors.merge.0',
                'Podaci nisu usklađeni. Uskladi latin_name, naziv, sliku, prevode ili aliase pre merge-a.',
            );
    }

    public function test_merge_duplicates_moves_data_to_primary_and_soft_deletes_secondary(): void
    {
        $primaryPlant = Plant::create([
            'name' => 'Kupus',
            'latin_name' => 'Brassica oleracea',
            'image_url' => null,
            'validation_status' => 'verified',
        ]);

        $secondaryPlant = Plant::create([
            'name' => 'Kupus',
            'latin_name' => 'Brassica oleracea',
            'image_url' => 'https://images.test/kupus.jpg',
            'validation_status' => 'needs_review',
        ]);

        $secondaryPlant->aliases()->create([
            'locale' => 'en',
            'alias' => 'Cabbage',
            'normalized_alias' => 'cabbage',
            'source' => 'admin',
        ]);

        $secondaryPlant->translations()->create([
            'locale' => 'en',
            'name' => 'Cabbage',
            'is_primary' => false,
        ]);

        $user = User::factory()->create();
        $token = $user->createToken('plantmate-admin', ['plant-admin'])->plainTextToken;

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('possible_duplicates', 1);

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/admin/plants/duplicates/merge', [
                'selected_ids' => [$primaryPlant->id, $secondaryPlant->id],
                'primary_plant_id' => $primaryPlant->id,
            ])
            ->assertOk()
            ->assertJsonPath('primary_plant.id', $primaryPlant->id);

        $primaryPlant->refresh();

        $this->assertSame('https://images.test/kupus.jpg', $primaryPlant->image_url);
        $this->assertDatabaseHas('plant_aliases', [
            'plant_id' => $primaryPlant->id,
            'locale' => 'en',
            'alias' => 'Cabbage',
        ]);
        $this->assertDatabaseHas('plant_translations', [
            'plant_id' => $primaryPlant->id,
            'locale' => 'en',
            'name' => 'Cabbage',
        ]);
        $this->assertSoftDeleted('plants', [
            'id' => $secondaryPlant->id,
        ]);

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/admin/plants/duplicates')
            ->assertOk()
            ->assertJsonCount(0);

        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('possible_duplicates', 0);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Plant;
use App\Models\PlantAlias;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StarterDictionaryImportCommandTest extends TestCase
{
    use RefreshDatabase;

    private ?string $defaultDictionaryBackup = null;

    protected function tearDown(): void
    {
        $defaultPath = storage_path('app/plantmate_starter_dictionary_v1.json');

        if ($this->defaultDictionaryBackup !== null) {
            file_put_contents($defaultPath, $this->defaultDictionaryBackup);
        } elseif (is_file($defaultPath)) {
            @unlink($defaultPath);
        }

        parent::tearDown();
    }

    public function test_imports_dictionary_from_default_storage_path(): void
    {
        $this->writeDefaultDictionary($this->sampleDictionaryPayload());

        $this->artisan('plantmate:import-starter-dictionary')
            ->expectsOutputToContain('Plants created:')
            ->expectsOutputToContain('Translations created:')
            ->expectsOutputToContain('Aliases created:')
            ->assertExitCode(0);

        $this->assertDatabaseHas('plants', [
            'latin_name' => 'Solanum lycopersicum',
            'name' => 'Paradajz',
            'source' => 'plantmate_starter_dictionary_v1',
        ]);

        $this->assertDatabaseHas('plant_translations', [
            'locale' => 'hr',
            'name' => 'Rajčica',
            'is_primary' => true,
        ]);

        $this->assertDatabaseHas('plant_aliases', [
            'locale' => 'sr',
            'alias' => 'Patlidžan',
            'normalized_alias' => 'patlidzan',
            'source' => 'dictionary',
        ]);
    }

    public function test_supports_optional_path_override(): void
    {
        $customPath = storage_path('app/custom_starter_dictionary.json');
        file_put_contents($customPath, json_encode($this->sampleDictionaryPayload(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        try {
            $this->artisan('plantmate:import-starter-dictionary', ['--path' => $customPath])
                ->expectsOutputToContain('Starter dictionary import complete.')
                ->assertExitCode(0);
        } finally {
            @unlink($customPath);
        }

        $this->assertDatabaseHas('plants', [
            'latin_name' => 'Pisum sativum',
            'name' => 'Grašak',
        ]);
    }

    public function test_second_run_does_not_create_duplicates_and_keeps_utf_normalization(): void
    {
        $this->writeDefaultDictionary($this->sampleDictionaryPayload());

        $this->artisan('plantmate:import-starter-dictionary')->assertExitCode(0);
        $this->artisan('plantmate:import-starter-dictionary')
            ->expectsOutputToContain('Plants created: 0')
            ->assertExitCode(0);

        $this->assertSame(3, Plant::query()->count());
        $this->assertSame(9, \App\Models\PlantTranslation::query()->count());
        $this->assertSame(17, PlantAlias::query()->count());

        $this->assertDatabaseHas('plant_aliases', [
            'alias' => 'Grašak',
            'normalized_alias' => 'grasak',
        ]);
        $this->assertDatabaseHas('plant_aliases', [
            'alias' => 'Rajčica',
            'normalized_alias' => 'rajcica',
        ]);
        $this->assertDatabaseHas('plant_aliases', [
            'alias' => 'Patlidžan',
            'normalized_alias' => 'patlidzan',
        ]);
    }

    public function test_reimport_removes_corrupted_dictionary_aliases_when_clean_alias_exists(): void
    {
        $this->writeDefaultDictionary($this->sampleDictionaryPayload());
        $this->artisan('plantmate:import-starter-dictionary')->assertExitCode(0);

        $plant = Plant::query()->where('latin_name', 'Solanum melongena')->firstOrFail();
        $alias = PlantAlias::query()
            ->where('plant_id', $plant->id)
            ->where('locale', 'sr')
            ->where('normalized_alias', 'patlidzan')
            ->firstOrFail();
        $alias->alias = 'Patlid?an';
        $alias->save();

        $this->artisan('plantmate:import-starter-dictionary')->assertExitCode(0);

        $this->assertDatabaseHas('plant_aliases', [
            'plant_id' => $plant->id,
            'locale' => 'sr',
            'alias' => 'Patlidžan',
            'normalized_alias' => 'patlidzan',
        ]);

        $this->assertDatabaseMissing('plant_aliases', [
            'plant_id' => $plant->id,
            'locale' => 'sr',
            'alias' => 'Patlid?an',
        ]);
    }

    public function test_imported_dictionary_entries_resolve_locally_before_manual_fallback(): void
    {
        $this->writeDefaultDictionary($this->sampleDictionaryPayload());
        $this->artisan('plantmate:import-starter-dictionary')->assertExitCode(0);

        $this->getJson('/api/plants/lookup?q=Paradajz')
            ->assertOk()
            ->assertJsonPath('result_source', 'local')
            ->assertJsonPath('candidates.0.latin_name', 'Solanum lycopersicum');

        $this->getJson('/api/plants/lookup?q=Rajčica')
            ->assertOk()
            ->assertJsonPath('result_source', 'local')
            ->assertJsonPath('candidates.0.latin_name', 'Solanum lycopersicum');

        $this->getJson('/api/plants/lookup?q=Grašak')
            ->assertOk()
            ->assertJsonPath('result_source', 'local')
            ->assertJsonPath('candidates.0.latin_name', 'Pisum sativum');

        $this->getJson('/api/plants/lookup?q=Grasak')
            ->assertOk()
            ->assertJsonPath('result_source', 'local')
            ->assertJsonPath('candidates.0.latin_name', 'Pisum sativum');

        $this->getJson('/api/plants/lookup?q=Eggplant')
            ->assertOk()
            ->assertJsonPath('result_source', 'local')
            ->assertJsonPath('candidates.0.latin_name', 'Solanum melongena');
    }

    /**
     * @return array<string, mixed>
     */
    private function sampleDictionaryPayload(): array
    {
        return [
            'meta' => [
                'name' => 'PlantMate Starter Plant Dictionary',
                'version' => 'test',
                'default_validation_status' => 'pending',
            ],
            'plants' => [
                [
                    'latin_name' => 'Solanum lycopersicum',
                    'validation_status' => 'pending',
                    'source' => 'plantmate_starter_dictionary_v1',
                    'translations' => [
                        'sr' => 'Paradajz',
                        'hr' => 'Rajčica',
                        'en' => 'Tomato',
                    ],
                    'aliases' => [
                        'sr' => ['Paradajz', 'Rajčica', 'Tomat'],
                        'hr' => ['Rajčica', 'Paradajz', 'Pomidor'],
                        'en' => ['Tomato', 'Garden tomato'],
                    ],
                ],
                [
                    'latin_name' => 'Pisum sativum',
                    'validation_status' => 'pending',
                    'source' => 'plantmate_starter_dictionary_v1',
                    'translations' => [
                        'sr' => 'Grašak',
                        'hr' => 'Grašak',
                        'en' => 'Pea',
                    ],
                    'aliases' => [
                        'sr' => ['Grašak', 'Grasak'],
                        'hr' => ['Grašak'],
                        'en' => ['Pea', 'Garden pea'],
                    ],
                ],
                [
                    'latin_name' => 'Solanum melongena',
                    'validation_status' => 'pending',
                    'source' => 'plantmate_starter_dictionary_v1',
                    'translations' => [
                        'sr' => 'Patlidžan',
                        'hr' => 'Patlidžan',
                        'en' => 'Eggplant',
                    ],
                    'aliases' => [
                        'sr' => ['Patlidžan', 'Patlidzan', 'Plavi patlidžan'],
                        'hr' => ['Patlidžan'],
                        'en' => ['Eggplant', 'Aubergine'],
                    ],
                ],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function writeDefaultDictionary(array $payload): void
    {
        $path = storage_path('app/plantmate_starter_dictionary_v1.json');

        if (is_file($path)) {
            $this->defaultDictionaryBackup = (string) file_get_contents($path);
        }

        file_put_contents($path, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Garden;
use App\Models\GardenPlantLibrary;
use App\Models\Plant;
use App\Models\User;
use App\Services\Plants\PlantImportService;
use Illuminate\Http\Request;

class GardenPlantLibraryController extends Controller
{
    public function __construct(
        private readonly PlantImportService $plantImportService,
    ) {
    }

    public function index(Request $request)
    {
        $validated = $request->validate([
            'garden_id' => 'required|exists:gardens,id',
        ]);

        return GardenPlantLibrary::query()
            ->with(['plant.aliases', 'plant.translations'])
            ->where('garden_id', $validated['garden_id'])
            ->orderByDesc('is_favorite')
            ->latest()
            ->get()
            ->map(function (GardenPlantLibrary $entry) {
                return [
                    'id' => $entry->id,
                    'library_entry_id' => $entry->id,
                    'garden_id' => $entry->garden_id,
                    'plant_id' => $entry->plant_id,
                    'custom_name' => $entry->custom_name,
                    'notes' => $entry->notes,
                    'is_favorite' => $entry->is_favorite,
                    'plant' => $this->serializePlant(
                        $entry->plant,
                        $entry->plant->source === 'manual' ? 'manual' : 'local',
                    ),
                ];
            })
            ->values();
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'garden_id' => 'required|exists:gardens,id',
            'plant_name' => 'required_without:plant_id|string|max:255',
            'plant_id' => 'nullable|exists:plants,id',
            'manual_entry' => 'nullable|boolean',
            'latin_name' => 'nullable|string|max:255',
            'local_name' => 'nullable|string|max:255',
            'matched_display_name' => 'nullable|string|max:255',
            'custom_name' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
            'is_favorite' => 'nullable|boolean',
        ]);

        $plant = !empty($validated['plant_id'])
            ? Plant::query()->findOrFail($validated['plant_id'])
            : $this->resolveOrCreatePendingPlant($validated);

        $customName = $validated['custom_name']
            ?? $validated['local_name']
            ?? $validated['matched_display_name']
            ?? null;

        $libraryEntry = $this->plantImportService->addPlantToGardenLibrary(
            $validated['garden_id'],
            $plant,
            [
                'custom_name' => $customName,
                'notes' => $validated['notes'] ?? null,
                'is_favorite' => $validated['is_favorite'] ?? false,
            ],
        );

        $message = !empty($validated['plant_id'])
            ? 'Biljka je dodata u biblioteku bašte.'
            : 'Biljka je dodata kao pending predlog i čeka admin proveru.';

        return response()->json([
            ...$libraryEntry->toArray(),
            'plant' => $this->serializePlant(
                $libraryEntry->plant,
                $libraryEntry->plant->source === 'manual' ? 'manual' : 'local',
            ),
            'message' => $message,
        ], $libraryEntry->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(GardenPlantLibrary $gardenPlantLibrary)
    {
        $gardenPlantLibrary->delete();

        return response()->noContent();
    }

    public function update(Request $request, GardenPlantLibrary $gardenPlantLibrary)
    {
        $validated = $request->validate([
            'custom_name' => 'nullable|string|max:255',
            'local_name' => 'nullable|string|max:255',
        ]);

        $displayName = $this->plantImportService->prepareLocalDisplayName(
            $validated['custom_name']
                ?? $validated['local_name']
                ?? null,
            $gardenPlantLibrary->plant,
        ) ?? $gardenPlantLibrary->custom_name;

        $gardenPlantLibrary->fill([
            'custom_name' => $displayName,
        ]);
        $gardenPlantLibrary->save();
        $gardenPlantLibrary = $gardenPlantLibrary->fresh('plant');

        return response()->json([
            ...$gardenPlantLibrary->toArray(),
            'plant' => $this->serializePlant(
                $gardenPlantLibrary->plant,
                $gardenPlantLibrary->plant->source === 'manual' ? 'manual' : 'local',
            ),
        ]);
    }

    private function resolveOrCreatePendingPlant(array $attributes): Plant
    {
        $searchName = trim((string) ($attributes['plant_name'] ?? ''));
        $searchLatinName = trim((string) ($attributes['latin_name'] ?? ''));
        $normalizedName = Plant::normalizeName($searchName);

        $existingPlant = Plant::query()
            ->where(function ($builder) use ($searchName, $searchLatinName, $normalizedName) {
                if ($searchName !== '') {
                    $builder
                        ->where('normalized_name', $normalizedName)
                        ->orWhere('name', $searchName);
                }

                if ($searchLatinName !== '') {
                    $builder->orWhere('latin_name', $searchLatinName);
                }
            })
            ->orderByRaw("case when validation_status = 'verified' then 0 when validation_status = 'pending' then 1 else 2 end")
            ->first();

        if ($existingPlant) {
            return $existingPlant;
        }

        $plant = $this->plantImportService->createManualPlant([
            'name' => $searchName,
            'latin_name' => $attributes['latin_name'] ?? null,
            'local_name' => $attributes['local_name'] ?? null,
            'source' => 'manual',
        ]);

        $garden = Garden::query()->find($attributes['garden_id'] ?? null);
        $submittedByUserId = null;

        if (is_string($garden?->owner_email) && trim($garden->owner_email) !== '') {
            $submittedByUserId = User::query()
                ->where('email', trim($garden->owner_email))
                ->value('id');
        }

        $plant->forceFill([
            'validation_status' => 'pending',
            'enrichment_status' => $plant->enrichment_status ?: 'basic',
            'enrichment_source' => null,
            'last_enrichment_error' => null,
            'submitted_by_user' => true,
            'submitted_by_user_id' => $submittedByUserId,
            'submitted_from_garden_id' => $garden?->id,
            'submitted_at' => now(),
        ])->save();

        return $plant->fresh(['synonyms', 'aliases', 'translations']);
    }

    private function serializePlant(Plant $plant, string $resultSource): array
    {
        $plant->loadMissing(['synonyms', 'aliases', 'translations']);

        $payload = [
            ...$plant->toArray(),
            'known_local_aliases' => collect([
                ...$plant->synonyms->pluck('display_name')->all(),
                ...$plant->synonyms->pluck('local_name')->all(),
                ...$plant->aliases->pluck('alias')->all(),
            ])
                ->filter(fn (mixed $value) => is_string($value) && trim($value) !== '')
                ->map(fn (string $value) => trim($value))
                ->reject(fn (string $value) => in_array($value, [$plant->name, $plant->latin_name], true))
                ->unique()
                ->values()
                ->all(),
            'result_source' => $resultSource,
            'enrichment_status' => $plant->enrichment_status,
            'last_enriched_at' => $plant->last_enriched_at?->toIso8601String(),
            'enrichment_source' => $plant->enrichment_source,
            'last_enrichment_error' => $plant->last_enrichment_error,
        ];

        if (($plant->validation_status ?? null) !== 'verified') {
            foreach ([
                'image_url',
                'reference_url',
                'description',
                'category',
                'sun_requirement',
                'sun_needs',
                'water_requirement',
                'water_needs',
                'soil_preference',
                'sun_level',
                'water_level',
                'soil_level',
                'companion_good',
                'companion_bad',
                'rotation_family',
                'sowing_months',
                'harvest_months',
                'harvest_timing',
                'common_pests',
                'common_diseases',
                'fertilization_notes',
                'care_notes',
                'enrichment_source',
                'enrichment_status',
                'last_enriched_at',
                'last_enrichment_error',
            ] as $restrictedField) {
                $payload[$restrictedField] = null;
            }
        }

        return $payload;
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Plant;
use App\Services\Plants\PlantImportService;
use App\Services\Plants\ProviderUnavailableException;
use App\Support\PlantNameNormalizer;
use Illuminate\Http\Request;

class PlantController extends Controller
{
    public function __construct(
        private readonly PlantImportService $plantImportService,
    ) {
    }

    public function index()
    {
        $query = Plant::query()
            ->with(['aliases', 'translations'])
            ->orderBy('name');

        if ($search = trim((string) request('search', ''))) {
            $normalizedSearch = Plant::normalizeName($search);

            $query->where(function ($builder) use ($search, $normalizedSearch) {
                $builder
                    ->where('normalized_name', 'like', '%' . $normalizedSearch . '%')
                    ->orWhere('name', 'like', '%' . $search . '%')
                    ->orWhere('latin_name', 'like', '%' . $search . '%')
                    ->orWhereHas('translations', function ($translationQuery) use ($search) {
                        $translationQuery->where('name', 'like', '%' . $search . '%');
                    })
                    ->orWhereHas('aliases', function ($aliasQuery) use ($normalizedSearch) {
                        $aliasQuery->where('normalized_alias', 'like', '%' . $normalizedSearch . '%');
                    });
            });
        }

        return $query->get()->map(fn (Plant $plant) => $this->serializePlant(
            $plant,
            $plant->source === 'manual' ? 'manual' : 'local',
        ));
    }

    public function create()
    {
        //
    }

    public function store(Request $request)
    {
        return $this->manual($request);
    }

    public function search(Request $request)
    {
        $validated = $request->validate([
            'q' => 'required|string|max:255',
        ]);

        $plant = $this->findLocalPlants($validated['q'])->first();

        if (!$plant) {
            return response()->json([
                'message' => 'Biljka nije pronađena u lokalnoj PlantMate bazi. Možete je predložiti za proveru.',
                'manual_fallback' => true,
            ], 404);
        }

        return response()->json([
            ...$this->serializePlant($plant, $plant->source === 'manual' ? 'manual' : 'local'),
            'message' => 'Biljka je pronađena u lokalnoj PlantMate bazi.',
        ]);
    }

    public function lookup(Request $request)
    {
        $validated = $request->validate([
            'q' => 'required|string|max:255',
        ]);

        $candidates = $this->findLocalPlants($validated['q']);

        if ($candidates->isEmpty()) {
            return response()->json([
                'message' => 'Biljka nije pronađena u lokalnoj PlantMate bazi. Možete je dodati kao pending predlog.',
                'manual_fallback' => true,
                'selection_required' => false,
                'candidates' => [],
                'result_source' => 'none',
                'provider_unavailable' => false,
            ], 404);
        }

        return response()->json([
            'message' => 'Biljka je pronađena u lokalnoj PlantMate bazi.',
            'manual_fallback' => false,
            'selection_required' => $candidates->count() > 1,
            'candidates' => $candidates
                ->map(fn (Plant $plant) => $this->serializePlant(
                    $plant,
                    $plant->source === 'manual' ? 'manual' : 'local',
                ))
                ->values()
                ->all(),
            'result_source' => 'local',
            'provider_unavailable' => false,
        ]);
    }

    public function manual(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'latin_name' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'local_name' => 'nullable|string|max:255',
            'category' => 'nullable|string|max:255',
            'sun_requirement' => 'nullable|string|max:255',
            'water_requirement' => 'nullable|string|max:255',
            'soil_preference' => 'nullable|string|max:255',
            'companion_good' => 'nullable',
            'companion_bad' => 'nullable',
            'rotation_family' => 'nullable|string|max:255',
            'sowing_months' => 'nullable',
            'harvest_months' => 'nullable',
            'harvest_timing' => 'nullable|string|max:255',
            'common_pests' => 'nullable',
            'common_diseases' => 'nullable',
            'fertilization_notes' => 'nullable|string',
            'source' => 'nullable|string|max:255',
            'external_id' => 'nullable|string|max:255',
        ]);

        $plant = $this->createPendingPlantSuggestion($validated);

        return response()->json([
            ...$this->serializePlant($plant, 'manual'),
            'message' => 'Biljka je sačuvana kao pending predlog za admin proveru.',
        ]);
    }

    public function show(Plant $plant)
    {
        $plant->loadMissing(['aliases', 'translations']);

        return $this->serializePlant(
            $plant,
            $plant->source === 'manual' ? 'manual' : 'local',
        );
    }

    public function refreshEnrichment(Request $request, Plant $plant)
    {
        if (($plant->validation_status ?? 'pending') === 'verified') {
            return response()->json([
                'message' => 'Verified biljke mogu da se osveze samo kroz admin panel.',
            ], 403);
        }

        try {
            $result = $this->plantImportService->refreshPlantEnrichment($plant, [
                'local_name' => $request->input('local_name'),
                'custom_name' => $request->input('custom_name'),
                'display_name' => $request->input('display_name'),
                'matched_display_name' => $request->input('matched_display_name'),
            ]);
        } catch (ProviderUnavailableException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'provider_unavailable' => true,
            ], 503);
        } catch (\DomainException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 422);
        }

        return response()->json([
            ...$this->serializePlant($result->plant, $result->resultSource, $result->displayName),
            'message' => PlantNameNormalizer::repairDisplayText($result->message ?: 'Podaci o kulturi su osveženi.'),
        ]);
    }

    public function edit(Plant $plant)
    {
        //
    }

    public function update(Request $request, Plant $plant)
    {
        //
    }

    public function destroy(Plant $plant)
    {
        //
    }

    private function serializePlant(
        Plant $plant,
        string $resultSource,
        ?string $displayName = null,
    ): array {
        $plant->loadMissing(['aliases', 'translations', 'synonyms']);

        $payload = [
            ...$plant->toArray(),
            'plant_id' => $plant->id,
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
            'matched_display_name' => $displayName,
            'enrichment_status' => $plant->enrichment_status,
            'last_enriched_at' => $plant->last_enriched_at?->toIso8601String(),
            'enrichment_source' => $plant->enrichment_source,
            'validation_status' => $plant->validation_status,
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

        return $this->repairResponseStrings($payload);
    }

    private function findLocalPlants(string $query)
    {
        $search = trim($query);
        $normalizedSearch = Plant::normalizeName($search);

        return Plant::query()
            ->with(['aliases', 'translations'])
            ->where(function ($builder) use ($search, $normalizedSearch) {
                $builder
                    ->where('normalized_name', 'like', '%' . $normalizedSearch . '%')
                    ->orWhere('name', 'like', '%' . $search . '%')
                    ->orWhere('latin_name', 'like', '%' . $search . '%')
                    ->orWhereHas('translations', function ($translationQuery) use ($search) {
                        $translationQuery->where('name', 'like', '%' . $search . '%');
                    })
                    ->orWhereHas('aliases', function ($aliasQuery) use ($normalizedSearch) {
                        $aliasQuery->where('normalized_alias', 'like', '%' . $normalizedSearch . '%');
                    });
            })
            ->orderByRaw("case when validation_status = 'verified' then 0 when validation_status = 'pending' then 1 else 2 end")
            ->orderBy('name')
            ->limit(10)
            ->get();
    }

    private function createPendingPlantSuggestion(array $attributes): Plant
    {
        $plant = $this->plantImportService->createManualPlant([
            'name' => $attributes['name'],
            'latin_name' => $attributes['latin_name'] ?? null,
            'description' => $attributes['description'] ?? null,
            'local_name' => $attributes['local_name'] ?? null,
            'category' => $attributes['category'] ?? null,
            'source' => 'manual',
        ]);

        $plant->forceFill([
            'validation_status' => 'pending',
            'enrichment_status' => $plant->enrichment_status ?: 'basic',
            'enrichment_source' => null,
            'last_enrichment_error' => null,
            'submitted_by_user' => true,
            'submitted_at' => now(),
        ])->save();

        return $plant->fresh(['aliases', 'translations', 'synonyms']);
    }

    private function repairResponseStrings(mixed $value): mixed
    {
        if (is_string($value)) {
            return PlantNameNormalizer::repairDisplayText($value);
        }

        if (is_array($value)) {
            return array_map(fn (mixed $item) => $this->repairResponseStrings($item), $value);
        }

        return $value;
    }
}

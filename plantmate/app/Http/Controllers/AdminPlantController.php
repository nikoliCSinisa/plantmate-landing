<?php

namespace App\Http\Controllers;

use App\Models\Plant;
use App\Services\Admin\AdminPlantReviewService;
use App\Services\Admin\AdminPlantSuggestionService;
use App\Support\PlantNameNormalizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminPlantController extends Controller
{
    public function __construct(
        private readonly AdminPlantReviewService $reviewService,
        private readonly AdminPlantSuggestionService $suggestionService,
    ) {
    }

    public function dashboard()
    {
        return response()->json($this->reviewService->getDashboardStats());
    }

    public function duplicateGroups()
    {
        return response()->json($this->reviewService->getDuplicateGroups());
    }

    public function showDuplicateGroup(string $groupKey)
    {
        $group = $this->reviewService->getDuplicateGroup($groupKey);

        abort_if($group === null, 404);

        $duplicateIds = $this->reviewService->getPossibleDuplicatePlantIds();
        $signalsByPlant = $this->reviewService->getSignalsForPlantIds($group['plant_ids']);
        $plants = $this->reviewService->loadDuplicateGroupPlants($group['plant_ids'])
            ->map(fn (Plant $plant) => $this->serializePlant(
                $plant,
                $duplicateIds,
                true,
                $signalsByPlant[$plant->id] ?? [],
            ))
            ->values();

        return response()->json([
            'group_key' => $group['group_key'],
            'plant_ids' => $group['plant_ids'],
            'size' => count($group['plant_ids']),
            'status' => 'active',
            'plants' => $plants,
        ]);
    }

    public function ignoreDuplicateGroup(string $groupKey)
    {
        $group = $this->reviewService->ignoreDuplicateGroup($groupKey);

        abort_if($group === null, 404);

        return response()->json([
            'ok' => true,
            'message' => 'Grupa je označena kao "Nisu duplikati" i više se neće prikazivati u aktivnom pregledu.',
        ]);
    }

    public function reviewQueue(Request $request)
    {
        $validated = $request->validate([
            'search' => 'nullable|string|max:255',
            'per_page' => 'nullable|integer|min:1|max:100',
            'filter' => ['nullable', 'string', Rule::in($this->reviewService->getAvailableFilters())],
        ]);

        $duplicateIds = $this->reviewService->getPossibleDuplicatePlantIds();
        $query = Plant::query()
            ->with(['aliases', 'translations', 'duplicateOfPlant'])
            ->orderByRaw("case when submitted_by_user = 1 and validation_status in ('pending', 'needs_review') then 0 else 1 end")
            ->orderByRaw("case when validation_status = 'needs_review' then 0 else 1 end")
            ->orderBy('updated_at', 'desc')
            ->orderBy('id', 'desc');

        $this->reviewService->applyReviewQueueFilter($query, $validated['filter'] ?? null);

        if ($search = trim((string) ($validated['search'] ?? ''))) {
            $normalizedSearch = Plant::normalizeName($search);

            $query->where(function ($builder) use ($search, $normalizedSearch) {
                $builder
                    ->where('name', 'like', '%' . $search . '%')
                    ->orWhere('latin_name', 'like', '%' . $search . '%')
                    ->orWhere('normalized_name', 'like', '%' . $normalizedSearch . '%')
                    ->orWhereHas('aliases', function ($aliasQuery) use ($normalizedSearch) {
                        $aliasQuery->where('normalized_alias', 'like', '%' . $normalizedSearch . '%');
                    })
                    ->orWhereHas('translations', function ($translationQuery) use ($search) {
                        $translationQuery->where('name', 'like', '%' . $search . '%');
                    });
            });
        }

        $plants = $query
            ->paginate((int) ($validated['per_page'] ?? 25))
            ->through(fn (Plant $plant) => $this->serializePlant($plant, $duplicateIds));

        return response()->json($plants);
    }

    public function show(Plant $plant)
    {
        $duplicateIds = $this->reviewService->getPossibleDuplicatePlantIds();

        return response()->json(
            $this->serializePlant(
                $plant->loadMissing(['aliases', 'translations', 'synonyms', 'duplicateOfPlant']),
                $duplicateIds,
                true,
            )
        );
    }

    public function fetchSuggestions(Request $request, Plant $plant)
    {
        $validated = $request->validate([
            'source' => ['required', 'string', Rule::in(['auto', 'wikidata', 'perenual'])],
            'draft' => 'nullable|array',
            'draft.name' => 'nullable|string|max:255',
            'draft.latin_name' => 'nullable|string|max:255',
            'draft.aliases' => 'nullable|array',
            'draft.aliases.*.alias' => 'nullable|string|max:255',
            'draft.translations' => 'nullable|array',
            'draft.translations.*.name' => 'nullable|string|max:255',
        ]);

        return response()->json(
            $this->suggestionService->buildSuggestions(
                $plant->loadMissing(['aliases', 'translations', 'synonyms']),
                $validated['source'],
                $validated['draft'] ?? [],
            )
        );
    }

    public function lookup(Request $request)
    {
        $validated = $request->validate([
            'q' => 'nullable|string|max:255',
            'exclude_id' => 'nullable|integer',
        ]);

        $query = trim((string) ($validated['q'] ?? ''));
        $excludeId = isset($validated['exclude_id']) ? (int) $validated['exclude_id'] : null;
        $normalizedQuery = Plant::normalizeName($query);

        $plants = Plant::query()
            ->when($excludeId, fn (Builder $builder) => $builder->whereKeyNot($excludeId))
            ->when($query !== '', function (Builder $builder) use ($query, $normalizedQuery) {
                $builder->where(function (Builder $nested) use ($query, $normalizedQuery) {
                    $nested
                        ->where('name', 'like', '%' . $query . '%')
                        ->orWhere('latin_name', 'like', '%' . $query . '%')
                        ->orWhere('normalized_name', 'like', '%' . $normalizedQuery . '%')
                        ->orWhereHas('aliases', function (Builder $aliasQuery) use ($normalizedQuery) {
                            $aliasQuery->where('normalized_alias', 'like', '%' . $normalizedQuery . '%');
                        })
                        ->orWhereHas('translations', function (Builder $translationQuery) use ($query) {
                            $translationQuery->where('name', 'like', '%' . $query . '%');
                        });
                });
            })
            ->orderBy('name')
            ->limit(10)
            ->get(['id', 'name', 'latin_name']);

        return response()->json(
            $plants->map(fn (Plant $plant) => $this->serializePlantReference($plant))->values()
        );
    }

    public function mergeDuplicates(Request $request)
    {
        $validated = $request->validate([
            'selected_ids' => 'required|array|min:2',
            'selected_ids.*' => 'required|integer|distinct|exists:plants,id',
            'primary_plant_id' => 'required|integer|exists:plants,id',
        ]);

        $primaryPlant = $this->reviewService->mergePlants(
            $validated['selected_ids'],
            (int) $validated['primary_plant_id'],
        );

        $duplicateIds = $this->reviewService->getPossibleDuplicatePlantIds();

        return response()->json([
            'message' => 'Duplikati su uspešno spojeni.',
            'primary_plant' => $this->serializePlant($primaryPlant, $duplicateIds, true),
        ]);
    }

    public function update(Request $request, Plant $plant)
    {
        $validated = $request->validate([
            'name' => 'nullable|string|max:255',
            'latin_name' => 'nullable|string|max:255',
            'image_url' => 'nullable|string|max:2048',
            'reference_url' => 'nullable|string|max:2048',
            'description' => 'nullable|string',
            'category' => 'nullable|string|max:255',
            'sun_needs' => 'nullable|string|max:255',
            'water_needs' => 'nullable|string|max:255',
            'soil_preference' => 'nullable|string|max:255',
            'sun_level' => 'nullable|integer|min:0|max:5',
            'water_level' => 'nullable|integer|min:0|max:5',
            'soil_level' => 'nullable|integer|min:0|max:5',
            'sowing_months' => 'nullable|string|max:255',
            'harvest_months' => 'nullable|string|max:255',
            'harvest_timing' => 'nullable|string|max:255',
            'common_pests' => 'nullable|string',
            'common_diseases' => 'nullable|string',
            'companion_good' => 'nullable|array',
            'companion_good.*' => 'required|string|max:255',
            'companion_bad' => 'nullable|array',
            'companion_bad.*' => 'required|string|max:255',
            'rotation_family' => 'nullable|string|max:255',
            'fertilization_notes' => 'nullable|string',
            'care_notes' => 'nullable|string',
            'source' => 'nullable|string|max:255',
            'external_id' => 'nullable|string|max:255',
            'enrichment_source' => 'nullable|string|max:255',
            'enrichment_status' => 'nullable|string|max:255',
            'last_enrichment_error' => 'nullable|string',
            'validation_status' => ['required', 'string', Rule::in(['pending', 'needs_review', 'verified'])],
            'is_duplicate' => 'required|boolean',
            'duplicate_of_plant_id' => [
                Rule::requiredIf(fn () => filter_var($request->input('is_duplicate'), FILTER_VALIDATE_BOOLEAN)),
                'nullable',
                'integer',
                Rule::exists('plants', 'id'),
                Rule::notIn([$plant->id]),
            ],
            'aliases' => 'nullable|array',
            'aliases.*.id' => 'nullable|integer',
            'aliases.*.locale' => 'required|string|max:10',
            'aliases.*.alias' => 'required|string|max:255',
            'aliases.*.source' => 'nullable|string|max:255',
            'translations' => 'nullable|array',
            'translations.*.id' => 'nullable|integer',
            'translations.*.locale' => ['required', 'string', Rule::in(['sr', 'hr', 'en'])],
            'translations.*.name' => 'required|string|max:255',
            'translations.*.is_primary' => 'nullable|boolean',
        ], [
            'duplicate_of_plant_id.required' => 'Izaberi glavnu biljku na koju ovaj duplikat pokazuje.',
            'duplicate_of_plant_id.exists' => 'Izabrana glavna biljka više ne postoji.',
            'duplicate_of_plant_id.not_in' => 'Duplikat ne može pokazivati na istu biljku.',
        ]);

        $isDuplicate = (bool) $validated['is_duplicate'];
        $previousLatinName = $plant->latin_name;

        $plant->fill([
            'name' => $this->nullableString($validated['name'] ?? null) ?? $plant->name,
            'latin_name' => $this->nullableString($validated['latin_name'] ?? null),
            'image_url' => $this->nullableString($validated['image_url'] ?? null),
            'reference_url' => $this->nullableString($validated['reference_url'] ?? null),
            'description' => $this->nullableString($validated['description'] ?? null),
            'category' => $this->nullableString($validated['category'] ?? null),
            'sun_needs' => $this->nullableString($validated['sun_needs'] ?? null),
            'water_needs' => $this->nullableString($validated['water_needs'] ?? null),
            'soil_preference' => $this->nullableString($validated['soil_preference'] ?? null),
            'sun_level' => $validated['sun_level'] ?? null,
            'water_level' => $validated['water_level'] ?? null,
            'soil_level' => $validated['soil_level'] ?? null,
            'sowing_months' => $this->nullableString($validated['sowing_months'] ?? null),
            'harvest_months' => $this->nullableString($validated['harvest_months'] ?? null),
            'harvest_timing' => $this->nullableString($validated['harvest_timing'] ?? null),
            'common_pests' => $this->nullableString($validated['common_pests'] ?? null),
            'common_diseases' => $this->nullableString($validated['common_diseases'] ?? null),
            'companion_good' => $validated['companion_good'] ?? null,
            'companion_bad' => $validated['companion_bad'] ?? null,
            'rotation_family' => $this->nullableString($validated['rotation_family'] ?? null),
            'fertilization_notes' => $this->nullableString($validated['fertilization_notes'] ?? null),
            'care_notes' => $this->nullableString($validated['care_notes'] ?? null),
            'source' => $this->nullableString($validated['source'] ?? null),
            'external_id' => $this->nullableString($validated['external_id'] ?? null),
            'enrichment_source' => $this->nullableString($validated['enrichment_source'] ?? null),
            'enrichment_status' => $this->nullableString($validated['enrichment_status'] ?? null),
            'last_enrichment_error' => $this->nullableString($validated['last_enrichment_error'] ?? null),
            'validation_status' => $validated['validation_status'],
            'is_duplicate' => $isDuplicate,
            'duplicate_of_plant_id' => $isDuplicate ? (int) $validated['duplicate_of_plant_id'] : null,
        ]);

        if (Plant::normalizeName($previousLatinName) !== Plant::normalizeName($plant->latin_name)) {
            $plant->last_enrichment_error = null;

            if (($plant->enrichment_status ?? null) === 'failed') {
                $plant->enrichment_status = 'basic';
            }
        }

        $plant->save();

        $submittedAliases = collect($validated['aliases'] ?? [])
            ->map(function (array $alias) {
                $value = trim(PlantNameNormalizer::repairDisplayText((string) $alias['alias']));

                return [
                    'id' => $alias['id'] ?? null,
                    'locale' => trim((string) $alias['locale']) ?: 'sr',
                    'alias' => $value,
                    'normalized_alias' => Plant::normalizeName($value),
                    'source' => $this->nullableString($alias['source'] ?? null) ?? 'admin',
                ];
            })
            ->filter(fn (array $alias) => $alias['alias'] !== '')
            ->unique(fn (array $alias) => $alias['locale'] . '|' . $alias['normalized_alias'])
            ->values();

        $existingAliasIds = $plant->aliases()->pluck('id')->all();
        $keptAliasIds = [];

        foreach ($submittedAliases as $aliasPayload) {
            $aliasRecord = $plant->aliases()->updateOrCreate(
                [
                    'locale' => $aliasPayload['locale'],
                    'normalized_alias' => $aliasPayload['normalized_alias'],
                ],
                [
                    'alias' => $aliasPayload['alias'],
                    'source' => $aliasPayload['source'],
                ],
            );

            $keptAliasIds[] = $aliasRecord->id;
        }

        $aliasIdsToDelete = array_diff($existingAliasIds, $keptAliasIds);
        if ($aliasIdsToDelete !== []) {
            $plant->aliases()->whereIn('id', $aliasIdsToDelete)->delete();
        }

        $submittedTranslations = collect($validated['translations'] ?? [])
            ->map(function (array $translation) {
                return [
                    'id' => $translation['id'] ?? null,
                    'locale' => trim((string) $translation['locale']) ?: 'sr',
                    'name' => trim(PlantNameNormalizer::repairDisplayText((string) $translation['name'])),
                    'is_primary' => (bool) ($translation['is_primary'] ?? false),
                ];
            })
            ->filter(fn (array $translation) => $translation['name'] !== '')
            ->keyBy(fn (array $translation) => $translation['locale'])
            ->values();

        if ($submittedTranslations->where('locale', 'sr')->isEmpty()) {
            $submittedTranslations->prepend([
                'id' => null,
                'locale' => 'sr',
                'name' => $plant->name,
                'is_primary' => true,
            ]);
        }

        $submittedTranslations = $submittedTranslations
            ->map(function (array $translation) {
                $translation['is_primary'] = false;

                return $translation;
            })
            ->values();

        $srIndex = $submittedTranslations->search(fn (array $translation) => $translation['locale'] === 'sr');
        if ($srIndex !== false) {
            $srTranslation = $submittedTranslations[$srIndex];
            $srTranslation['is_primary'] = true;
            $submittedTranslations[$srIndex] = $srTranslation;
        }

        $existingTranslationIds = $plant->translations()->pluck('id')->all();
        $keptTranslationIds = [];

        foreach ($submittedTranslations as $translationPayload) {
            $translationRecord = $plant->translations()->updateOrCreate(
                ['locale' => $translationPayload['locale']],
                [
                    'name' => $translationPayload['name'],
                    'is_primary' => $translationPayload['is_primary'],
                ],
            );

            $keptTranslationIds[] = $translationRecord->id;
        }

        $translationIdsToDelete = array_diff($existingTranslationIds, $keptTranslationIds);
        if ($translationIdsToDelete !== []) {
            $plant->translations()->whereIn('id', $translationIdsToDelete)->delete();
        }

        $duplicateIds = $this->reviewService->getPossibleDuplicatePlantIds();

        return response()->json(
            $this->serializePlant(
                $plant->fresh(['aliases', 'translations', 'synonyms', 'duplicateOfPlant']),
                $duplicateIds,
                true,
            )
        );
    }

    public function destroy(Plant $plant)
    {
        $this->reviewService->deletePlant($plant);

        return response()->json([
            'ok' => true,
            'message' => 'Biljka je obrisana.',
        ]);
    }

    private function serializePlant(
        Plant $plant,
        array $duplicateIds,
        bool $includeFull = false,
        array $duplicateSignals = [],
    ): array
    {
        $plant->loadMissing(['aliases', 'translations', 'synonyms', 'duplicateOfPlant']);

        $payload = [
            ...$plant->toArray(),
            'duplicate_of_plant' => $plant->duplicateOfPlant
                ? $this->serializePlantReference($plant->duplicateOfPlant)
                : null,
            'known_local_aliases' => collect([
                ...$plant->aliases->pluck('alias')->all(),
                ...$plant->synonyms->pluck('display_name')->all(),
                ...$plant->synonyms->pluck('local_name')->all(),
            ])
                ->filter(fn ($value) => is_string($value) && trim($value) !== '')
                ->map(fn (string $value) => trim(PlantNameNormalizer::repairDisplayText($value)))
                ->unique()
                ->values()
                ->all(),
            'has_possible_duplicate' => in_array($plant->id, $duplicateIds, true),
            'duplicate_signals' => $duplicateSignals,
            'submitted_by_user' => (bool) $plant->submitted_by_user,
            'submitted_by_user_id' => $plant->submitted_by_user_id,
            'submitted_from_garden_id' => $plant->submitted_from_garden_id,
            'submitted_at' => $plant->submitted_at?->toIso8601String(),
        ];

        if (!$includeFull) {
            $payload = array_intersect_key($payload, array_flip([
                'id',
                'name',
                'latin_name',
                'image_url',
                'validation_status',
                'is_duplicate',
                'duplicate_of_plant_id',
                'duplicate_of_plant',
                'duplicate_signals',
                'aliases',
                'translations',
                'updated_at',
                'has_possible_duplicate',
                'submitted_by_user',
                'submitted_by_user_id',
                'submitted_from_garden_id',
                'submitted_at',
            ]));
        }

        return $this->repairResponseStrings($payload);
    }

    private function serializePlantReference(Plant $plant): array
    {
        return $this->repairResponseStrings([
            'id' => $plant->id,
            'name' => $plant->name,
            'latin_name' => $plant->latin_name,
        ]);
    }

    private function nullableString(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function repairResponseStrings(mixed $value): mixed
    {
        if (is_string($value)) {
            return PlantNameNormalizer::repairDisplayText($value);
        }

        if (!is_array($value)) {
            return $value;
        }

        foreach ($value as $key => $item) {
            $value[$key] = $this->repairResponseStrings($item);
        }

        return $value;
    }
}

<?php

namespace App\Services\Plants;

use App\Models\GardenPlantLibrary;
use App\Models\PlantAlias;
use App\Models\Plant;
use App\Models\PlantSynonym;
use App\Models\PlantTranslation;
use App\Support\PlantNameNormalizer;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;

class PlantImportService
{
    public function __construct(
        private readonly PlantProviderInterface $provider,
        private readonly PlantNormalizer $normalizer,
        private readonly WikidataPlantResolver $wikidataResolver,
        private readonly GbifTaxonomyValidator $gbifTaxonomyValidator,
        private readonly PerenualProviderStatusService $perenualStatusService,
        private readonly WikipediaSummaryService $wikipediaSummaryService,
    ) {
    }

    public function searchOrImportPlantByName(string $query): ?Plant
    {
        return $this->resolveSearchResultByName($query)?->plant;
    }

    public function lookupPlantCandidates(string $query): array
    {
        $query = trim($query);

        if ($query === '') {
            return [
                'result_source' => 'none',
                'selection_required' => false,
                'candidates' => [],
                'manual_fallback' => true,
            ];
        }

        $localCandidates = $this->findLocalPlantCandidates($query);

        if ($localCandidates !== []) {
            return [
                'result_source' => 'local',
                'selection_required' => count($localCandidates) > 1,
                'candidates' => $localCandidates,
            ];
        }

        $candidates = $this->discoverExternalIdentityCandidates([$query]);

        if ($candidates !== []) {
            return [
                'result_source' => 'wikidata',
                'selection_required' => true,
                'candidates' => $candidates,
            ];
        }

        return [
            'result_source' => 'none',
            'selection_required' => false,
            'candidates' => [],
            'manual_fallback' => true,
            'message' => 'Nismo pronašli kulturu preko spoljnog izvora. Pokušajte sa latinskim imenom ili proverite naziv.',
        ];
    }

    public function resolveSearchResultByName(string $query): ?ResolvedPlantResult
    {
        return $this->resolveAndEnrichPlant($query);
    }

    public function resolveAndEnrichPlant(
        string $searchTerm,
        array $context = [],
        ?Plant $existingPlant = null,
    ): ?ResolvedPlantResult {
        $query = trim($searchTerm);
        $normalizedQuery = Plant::normalizeName($query);
        $preferredDisplayName = $this->resolvePreferredDisplayName($query, $context, $existingPlant);

        if ($normalizedQuery === '' && !$existingPlant) {
            return null;
        }

        $localPlant = $query !== '' ? $this->findLocalPlantByName($query) : null;
        $canonicalLocalPlant = $query !== ''
            ? $this->findCanonicalLocalPlantByQuery($query, $existingPlant?->id)
            : null;

        if (
            $canonicalLocalPlant
            && (!$localPlant || $this->normalizeLocalName($localPlant['plant']->latin_name) === null)
        ) {
            $localPlant = $canonicalLocalPlant;
        }

        if ($existingPlant) {
            return $this->resolveAndRefreshExistingPlant(
                $existingPlant,
                $query,
                $preferredDisplayName,
                $context,
                $localPlant,
            );
        }

        if ($localPlant) {
            $resultSource = $localPlant['plant']->source === 'manual' ? 'manual' : 'local';
            $resolvedPlant = $this->resolveCanonicalIdentityForExistingPlant(
                $localPlant['plant'],
                [
                    'name' => $query,
                    'local_name' => $localPlant['display_name'] ?: $preferredDisplayName,
                    'matched_display_name' => $localPlant['display_name'] ?: $preferredDisplayName,
                ],
                $localPlant['display_name'] ?: $preferredDisplayName,
            );
            $this->attachLocalNameSynonym(
                $resolvedPlant,
                $localPlant['display_name'] ?: $preferredDisplayName,
                $resolvedPlant->latin_name,
            );

            return new ResolvedPlantResult(
                $resolvedPlant->fresh(),
                $resultSource,
                $localPlant['display_name'] ?: $preferredDisplayName,
            );
        }

        $canonicalResult = $this->resolveCanonicalIdentityResult([
            'name' => $query,
            'local_name' => $preferredDisplayName,
            'matched_display_name' => $preferredDisplayName,
        ], $preferredDisplayName);

        if ($canonicalResult) {
            return $canonicalResult;
        }

        if ($this->getProviderName() === 'mock') {
            $providerContext = $this->legacyProviderLookupContext($query);

            foreach ($providerContext['queries'] as $providerQuery) {
                $providerResult = $this->provider->searchPlantByName($providerQuery);

                if (!$providerResult) {
                    continue;
                }

                $externalId = $providerResult['id'] ?? null;
                $details = $externalId
                    ? $this->provider->getPlantDetails($externalId)
                    : null;
                $normalizedPlant = $this->normalizer->normalize(
                    $this->getProviderName(),
                    $providerResult,
                    $details,
                );
                $savedPlant = $this->saveNormalizedPlant($normalizedPlant);
                $this->attachLocalNameSynonym(
                    $savedPlant,
                    $providerContext['synonym_display_name'] ?: $preferredDisplayName,
                    $savedPlant->latin_name,
                );

                return new ResolvedPlantResult(
                    $savedPlant->fresh(),
                    'provider',
                    $providerContext['synonym_display_name'] ?: $preferredDisplayName,
                );
            }
        }

        return null;
    }

    public function findLocalPlantByName(string $query): ?array
    {
        return $this->findBestLocalPlantMatch($query);
    }

    private function findCanonicalLocalPlantByQuery(string $query, ?int $excludePlantId = null): ?array
    {
        return $this->findBestLocalPlantMatch(
            $query,
            $excludePlantId,
            true,
        );
    }

    public function createManualPlant(array $attributes): Plant
    {
        $normalizedAttributes = $this->normalizer->normalizeManual($attributes);
        $localName = $this->prepareLocalDisplayName($attributes['local_name'] ?? null);
        $plant = $this->saveNormalizedPlant($normalizedAttributes);
        $this->attachLocalNameSynonym($plant, $localName, $normalizedAttributes['latin_name'] ?? null);

        return $this->applyValidationStatus($plant, null, false);
    }

    private function neutralReviewMessage(): string
    {
        return 'Podaci o kulturi čekaju verifikaciju. Do tada prikazujemo samo osnovne podatke.';
    }

    public function resolveManualPlant(array $attributes): ?ResolvedPlantResult
    {
        $latinName = $this->normalizeLocalName($attributes['latin_name'] ?? null);
        $localName = $this->prepareLocalDisplayName($attributes['local_name'] ?? null);
        $name = $this->normalizeLocalName($attributes['name'] ?? null);

        $queries = array_values(array_unique(array_filter([
            $latinName,
            $localName,
            $name,
        ])));

        if ($latinName === null) {
            $localPlantResult = $this->resolveLocalSearchResultByQueries($queries);

            if ($localPlantResult) {
                $plant = $this->resolveCanonicalIdentityForExistingPlant(
                    $localPlantResult->plant,
                    $attributes,
                    $localName ?: $name,
                );

                $this->attachLocalNameSynonym(
                    $plant,
                    $localName ?: $name,
                    $plant->latin_name,
                );

                return new ResolvedPlantResult(
                    $plant->fresh(),
                    $localPlantResult->resultSource,
                    $localPlantResult->displayName ?: $localName ?: $name,
                    $localPlantResult->message,
                );
            }

            $canonicalResult = $this->resolveCanonicalIdentityResult(
                $attributes,
                $localName ?: $name,
            );

            if ($canonicalResult) {
                return $canonicalResult;
            }
        }

        foreach ($queries as $query) {
            $plantResult = $this->resolveSearchResultByName($query);

            if (!$plantResult) {
                continue;
            }

            $plant = $this->resolveCanonicalIdentityForExistingPlant(
                $plantResult->plant,
                $attributes,
                $localName ?: $name,
            );

            $this->attachLocalNameSynonym(
                $plant,
                $localName ?: $name,
                $latinName ?: $plant->latin_name,
            );

            return new ResolvedPlantResult(
                $plant->fresh(),
                $plantResult->resultSource,
                $plantResult->displayName ?: $localName ?: $name,
                $plantResult->message,
            );
        }

        $manualPlant = $this->createManualPlant([
            ...$attributes,
            'name' => $latinName ?: $name,
            'latin_name' => $latinName,
            'local_name' => $localName ?: $name,
            'source' => 'manual',
        ]);

        return new ResolvedPlantResult(
            $manualPlant,
            'manual',
            $localName ?: $name,
        );
    }

    public function resolvePlantForLibrary(array $attributes): Plant
    {
        return $this->resolvePlantForLibraryResult($attributes)->plant;
    }

    public function resolvePlantForLibraryResult(array $attributes): ResolvedPlantResult
    {
        if (!empty($attributes['plant_id'])) {
            $plant = Plant::findOrFail($attributes['plant_id']);
            $localDisplayName = $this->prepareLocalDisplayName($attributes['local_name'] ?? null, $plant);
            $this->attachLocalNameSynonym(
                $plant,
                $localDisplayName,
                $attributes['latin_name'] ?? $plant->latin_name,
            );

            return new ResolvedPlantResult(
                $plant,
                $plant->source === 'manual' ? 'manual' : 'local',
                $localDisplayName,
            );
        }

        if (!empty($attributes['external_id'])) {
            return $this->importSelectedIdentityCandidate($attributes);
        }

        $plantName = (string) ($attributes['plant_name'] ?? $attributes['name'] ?? '');
        $latinName = $this->normalizeLocalName($attributes['latin_name'] ?? null);
        $localName = $this->prepareLocalDisplayName($attributes['local_name'] ?? null);
        $queries = array_values(array_unique(array_filter([
            $plantName,
            $localName,
            $latinName,
        ])));

        if ($latinName === null) {
            $localPlantResult = $this->resolveLocalSearchResultByQueries($queries);

            if ($localPlantResult) {
                $plant = $this->resolveCanonicalIdentityForExistingPlant(
                    $localPlantResult->plant,
                    $attributes,
                    $localName ?: $plantName,
                );

                $this->attachLocalNameSynonym(
                    $plant,
                    $localName,
                    $plant->latin_name,
                );

                return new ResolvedPlantResult(
                    $plant->fresh(),
                    $localPlantResult->resultSource,
                    $localName ?: $localPlantResult->displayName,
                    $localPlantResult->message,
                );
            }

            $canonicalResult = $this->resolveCanonicalIdentityResult(
                $attributes,
                $localName ?: $plantName,
            );

            if ($canonicalResult) {
                return $canonicalResult;
            }
        }

        $plantResult = null;

        foreach ($queries as $query) {
            $plantResult = $this->resolveSearchResultByName($query);

            if ($plantResult) {
                break;
            }
        }

        if ($plantResult) {
            $plant = $this->resolveCanonicalIdentityForExistingPlant(
                $plantResult->plant,
                $attributes,
                $localName ?: $plantName,
            );

            $this->attachLocalNameSynonym(
                $plant,
                $localName,
                $latinName ?: $plant->latin_name,
            );

            return new ResolvedPlantResult(
                $plant->fresh(),
                $plantResult->resultSource,
                $localName ?: $plantResult->displayName,
                $plantResult->message,
            );
        }

        if (($attributes['manual_entry'] ?? false) === true) {
            $manualPlant = $this->createManualPlant([
                'name' => $latinName ?: ($localName ?: $plantName),
                'latin_name' => $latinName,
                'local_name' => $localName ?: $plantName,
                'source' => 'manual',
            ]);

            return new ResolvedPlantResult(
                $manualPlant,
                'manual',
                $localName ?: $plantName,
            );
        }
        throw new \DomainException(
            'Nismo pronašli kulturu preko spoljnog izvora. Pokušajte sa latinskim imenom ili proverite naziv.'
        );
    }

    public function addPlantToGardenLibrary(int $gardenId, Plant $plant, array $attributes = []): GardenPlantLibrary
    {
        $entry = GardenPlantLibrary::query()->firstOrCreate(
            [
                'garden_id' => $gardenId,
                'plant_id' => $plant->id,
            ],
            [
                'custom_name' => $this->prepareLocalDisplayName($attributes['custom_name'] ?? null, $plant),
                'notes' => $attributes['notes'] ?? null,
                'is_favorite' => $attributes['is_favorite'] ?? false,
            ],
        );

        if (!$entry->wasRecentlyCreated) {
            $entry->fill([
                'custom_name' => $this->prepareLocalDisplayName($attributes['custom_name'] ?? null, $plant)
                    ?? $entry->custom_name,
                'notes' => $attributes['notes'] ?? $entry->notes,
                'is_favorite' => $attributes['is_favorite'] ?? $entry->is_favorite,
            ]);
            $entry->save();
        }

        return $entry->load('plant');
    }

    public function hydrateStoredReferenceFallbacks(Plant $plant, array $context = []): Plant
    {
        if (!$this->canUseWikipediaFallback($plant, $context)) {
            return $plant;
        }

        if (
            $plant->image_url
            && $plant->reference_url
            && is_string($plant->description)
            && trim($plant->description) !== ''
            && !$this->descriptionLooksGeneric($plant->description)
        ) {
            return $plant;
        }

        return $this->hydrateReferenceFallbacks($plant, $context);
    }

    public function saveNormalizedPlant(array $attributes): Plant
    {
        $normalizedName = Plant::normalizeName($attributes['name'] ?? '');
        $normalizedLatinName = Plant::normalizeName($attributes['latin_name'] ?? '');

        $plantQuery = Plant::query();
        $plant = null;

        if (!empty($attributes['external_id']) && !empty($attributes['source'])) {
            $plant = (clone $plantQuery)->where('external_id', (string) $attributes['external_id'])
                ->where('source', $attributes['source']);
            $plant = $plant->first();
        }

        if (!$plant && $normalizedLatinName !== '') {
            $plant = (clone $plantQuery)
                ->whereRaw('LOWER(latin_name) = ?', [$normalizedLatinName])
                ->first();
        }

        if (!$plant) {
            $plant = (clone $plantQuery)
                ->where('normalized_name', $normalizedName)
                ->orWhereRaw('LOWER(name) = ?', [$normalizedName])
                ->first();
        }
        $preparedAttributes = $this->preparePlantAttributes($attributes);

        if ($plant) {
            $plant->fill($this->mergePlantAttributes($plant, $preparedAttributes));

             if (!$plant->enrichment_status) {
                $plant->enrichment_status = $this->resolveEnrichmentStatus($plant);
            }

            $plant->save();
            $this->upsertPlantAlias($plant, $plant->name, 'sr', 'repair');

            return $plant->fresh();
        }

        $newPlant = new Plant($preparedAttributes);

        if (!$newPlant->enrichment_status) {
            $newPlant->enrichment_status = $this->resolveEnrichmentStatus($newPlant);
        }

        $newPlant->save();
        $this->upsertPlantAlias($newPlant, $newPlant->name, 'sr', 'repair');

        return $newPlant->fresh();
    }

    public function prepareLocalDisplayName(mixed $value, ?Plant $plant = null): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $normalizedLocalName = $this->normalizeLocalName($value);

        if ($normalizedLocalName === null) {
            return null;
        }

        $preferredDisplayName = PlantSynonym::normalizeDisplayName($value);
        $existingDisplayName = PlantAlias::query()
            ->where('normalized_alias', Plant::normalizeName($normalizedLocalName))
            ->when($plant, fn ($query) => $query->orderByRaw(
                'CASE WHEN plant_id = ? THEN 0 ELSE 1 END',
                [$plant->id],
            ))
            ->value('alias')
            ?? PlantSynonym::query()
                ->where('search_name', PlantSynonym::normalizeName($normalizedLocalName))
                ->when($plant, fn ($query) => $query->orderByRaw(
                    'CASE WHEN plant_id = ? THEN 0 ELSE 1 END',
                    [$plant->id],
                ))
                ->value('display_name');

        return PlantSynonym::preferredDisplayName($value)
            ?: $existingDisplayName
            ?: $preferredDisplayName;
    }

    private function attachLocalNameSynonym(
        Plant $plant,
        ?string $localName,
        ?string $latinName = null,
        string $source = 'user',
    ): void
    {
        if (!$localName) {
            return;
        }

        $storedLocalName = PlantSynonym::normalizeLocalName($localName);
        $normalizedLocalName = PlantSynonym::normalizeName($localName);

        if (!$storedLocalName || $normalizedLocalName === '' || Plant::normalizeName($plant->name) === $normalizedLocalName) {
            return;
        }

        $providerSearchName = PlantSynonym::normalizeName($latinName ?: $plant->latin_name ?: $localName);
        $displayName = $this->prepareLocalDisplayName($localName, $plant);

        $synonym = PlantSynonym::query()->firstOrNew([
            'local_name' => $storedLocalName,
            'search_name' => $normalizedLocalName,
        ]);
        $synonym->fill([
            'plant_id' => $plant->id,
            'provider_search_name' => $providerSearchName,
            'display_name' => $displayName,
            'alias_type' => 'local_name',
            'source' => $source,
        ]);
        $synonym->save();

        $this->upsertPlantTranslation(
            $plant,
            $displayName ?: $storedLocalName,
            'sr',
            true,
        );
        $this->upsertPlantAlias(
            $plant,
            $displayName ?: $storedLocalName,
            'sr',
            $source,
        );
        $this->upsertPlantAlias(
            $plant,
            $storedLocalName,
            'sr',
            $source,
        );
    }

    private function syncCanonicalSynonymSearchNames(Plant $plant, ?string $latinName = null): void
    {
        $providerSearchName = PlantSynonym::normalizeName($latinName ?: $plant->latin_name ?: $plant->name);

        if ($providerSearchName === '') {
            return;
        }

        PlantSynonym::query()
            ->where('plant_id', $plant->id)
            ->where(function ($query) use ($providerSearchName) {
                $query
                    ->whereNull('provider_search_name')
                    ->orWhere('provider_search_name', '')
                    ->orWhere('provider_search_name', '!=', $providerSearchName);
            })
            ->update([
                'provider_search_name' => $providerSearchName,
            ]);
    }

    private function preparePlantAttributes(array $attributes): array
    {
        return [
            'name' => trim((string) ($attributes['name'] ?? '')),
            'latin_name' => $attributes['latin_name'] ?? null,
            'category' => $attributes['category'] ?? null,
            'description' => $attributes['description'] ?? null,
            'sun_requirement' => $attributes['sun_requirement'] ?? null,
            'water_requirement' => $attributes['water_requirement'] ?? null,
            'soil_preference' => $attributes['soil_preference'] ?? null,
            'companion_good' => $attributes['companion_good'] ?? null,
            'companion_bad' => $attributes['companion_bad'] ?? null,
            'rotation_family' => $attributes['rotation_family'] ?? null,
            'sowing_months' => $attributes['sowing_months'] ?? null,
            'harvest_months' => $attributes['harvest_months'] ?? null,
            'harvest_timing' => $attributes['harvest_timing'] ?? null,
            'common_pests' => $attributes['common_pests'] ?? null,
            'common_diseases' => $attributes['common_diseases'] ?? null,
            'fertilization_notes' => $attributes['fertilization_notes'] ?? null,
            'source' => $attributes['source'] ?? 'manual',
            'external_id' => $attributes['external_id'] ?? null,
            'enrichment_status' => $attributes['enrichment_status'] ?? null,
            'last_enriched_at' => $attributes['last_enriched_at'] ?? null,
            'enrichment_source' => $attributes['enrichment_source'] ?? null,
            'validation_status' => $attributes['validation_status'] ?? 'pending',
            'last_enrichment_error' => $attributes['last_enrichment_error'] ?? null,
            'image_url' => $attributes['image_url'] ?? null,
            'reference_url' => $attributes['reference_url'] ?? null,
        ];
    }

    private function mergePlantAttributes(Plant $plant, array $attributes): array
    {
        $merged = [];

        foreach ($attributes as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            if (in_array($key, ['companion_good', 'companion_bad'], true)) {
                $merged[$key] = $value;
                continue;
            }

            if (in_array($key, ['enrichment_status', 'last_enriched_at', 'enrichment_source', 'validation_status', 'last_enrichment_error'], true)) {
                $merged[$key] = $value;
                continue;
            }

            if (in_array($key, ['image_url', 'reference_url'], true)) {
                $merged[$key] = $value;
                continue;
            }

            if (!$plant->{$key}) {
                $merged[$key] = $value;
            }
        }

        return $merged;
    }

    private function getProviderName(): string
    {
        return match ($this->provider::class) {
            PerenualPlantProvider::class => 'perenual',
            MockPlantProvider::class => 'mock',
            default => config('plant-providers.default_provider', 'mock'),
        };
    }

    private function legacyProviderLookupContext(string $query): array
    {
        $normalizedQuery = Plant::normalizeName($query);
        $alias = $normalizedQuery !== ''
            ? PlantAlias::query()->where('normalized_alias', $normalizedQuery)->first()
            : null;
        $synonym = $normalizedQuery !== ''
            ? PlantSynonym::query()
                ->where('search_name', $normalizedQuery)
                ->orWhere('local_name', PlantSynonym::normalizeLocalName($query))
                ->first()
            : null;

        return [
            'queries' => array_values(array_unique(array_filter([
                trim($query),
                $alias?->plant?->latin_name,
                $synonym?->provider_search_name,
                $synonym?->plant?->latin_name,
            ], fn (mixed $value) => is_string($value) && trim($value) !== ''))),
            'synonym_display_name' => $alias?->alias ?: $synonym?->display_name,
        ];
    }

    private function normalizeLocalName(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $trimmed = preg_replace('/\s+/u', ' ', trim($value));

        return $trimmed !== '' ? $trimmed : null;
    }

    private function findLocalPlantCandidates(string $query): array
    {
        $queryVariants = $this->queryStringVariants($query);
        $normalizedVariants = collect($queryVariants)
            ->map(fn (string $variant) => Plant::normalizeName($variant))
            ->filter(fn (string $variant) => $variant !== '')
            ->unique()
            ->values()
            ->all();
        $localVariants = collect($queryVariants)
            ->map(fn (string $variant) => PlantSynonym::normalizeLocalName($variant))
            ->filter(fn (string $variant) => $variant !== '')
            ->unique()
            ->values()
            ->all();
        $normalizedSearch = $normalizedVariants[0] ?? '';
        $localSearch = $localVariants[0] ?? null;

        if ($normalizedSearch === '' && $localSearch === null) {
            return [];
        }

        /** @var Collection<int, Plant> $plants */
        $plants = Plant::query()
            ->with(['aliases', 'translations', 'synonyms'])
            ->where(function ($builder) use ($queryVariants, $normalizedVariants, $localVariants) {
                foreach ($normalizedVariants as $normalizedVariant) {
                    $builder
                        ->orWhere('normalized_name', 'like', '%' . $normalizedVariant . '%')
                        ->orWhereHas('aliases', function ($aliasQuery) use ($normalizedVariant) {
                            $aliasQuery->where('normalized_alias', 'like', '%' . $normalizedVariant . '%');
                        })
                        ->orWhereHas('synonyms', function ($synonymQuery) use ($normalizedVariant) {
                            $synonymQuery
                                ->where('search_name', 'like', '%' . $normalizedVariant . '%')
                                ->orWhere('provider_search_name', 'like', '%' . $normalizedVariant . '%');
                        });
                }

                foreach ($queryVariants as $variant) {
                    $builder
                        ->orWhere('name', 'like', '%' . $variant . '%')
                        ->orWhere('latin_name', 'like', '%' . $variant . '%')
                        ->orWhereHas('translations', function ($translationQuery) use ($variant) {
                            $translationQuery->where('name', 'like', '%' . $variant . '%');
                        });
                }

                foreach ($localVariants as $localVariant) {
                    $builder->orWhereHas('synonyms', function ($synonymQuery) use ($localVariant) {
                        $synonymQuery->where('local_name', 'like', '%' . $localVariant . '%');
                    });
                }
            })
            ->orderBy('name')
            ->limit(8)
            ->get();

        return $plants->map(function (Plant $plant) use ($normalizedSearch) {
            $matchedDisplayName = $plant->aliases
                ->first(fn (PlantAlias $alias) => $alias->normalized_alias === $normalizedSearch)
                ?->alias
                ?: $plant->synonyms
                    ->first(fn (PlantSynonym $synonym) => $synonym->search_name === $normalizedSearch)
                    ?->display_name
                ?: $plant->translations->firstWhere('locale', 'sr')?->name;

            return $this->hydrateIdentityCandidateMedia([
                ...$plant->toArray(),
                'plant_id' => $plant->id,
                'external_id' => $plant->external_id,
                'result_source' => $plant->source === 'manual' ? 'manual' : 'local',
                'matched_display_name' => $matchedDisplayName,
                'wikipedia_url' => $plant->reference_url,
                'source_url' => $plant->reference_url,
                'image_url' => $plant->image_url,
            ], $plant);
        })->values()->all();
    }

    private function resolveLocalSearchResultByQueries(array $queries): ?ResolvedPlantResult
    {
        foreach ($queries as $query) {
            $localPlant = $this->findBestLocalPlantMatch($query);

            if (!$localPlant) {
                continue;
            }

            $resultSource = $localPlant['plant']->source === 'manual' ? 'manual' : 'local';

            return new ResolvedPlantResult(
                $localPlant['plant'],
                $resultSource,
                $localPlant['display_name'],
            );
        }

        return null;
    }

    private function findBestLocalPlantMatch(
        string $query,
        ?int $excludePlantId = null,
        bool $requireLatinName = false,
    ): ?array {
        $normalizedQuery = Plant::normalizeName($query);
        $localQuery = PlantSynonym::normalizeLocalName($query);

        if ($normalizedQuery === '' && $localQuery === '') {
            return null;
        }

        $candidates = collect($this->findLocalPlantCandidates($query))
            ->filter(fn (mixed $candidate) => is_array($candidate) && isset($candidate['plant_id']))
            ->filter(function (array $candidate) use ($excludePlantId, $requireLatinName) {
                if ($excludePlantId && (int) ($candidate['plant_id'] ?? 0) === $excludePlantId) {
                    return false;
                }

                if ($requireLatinName) {
                    return $this->normalizeLocalName($candidate['latin_name'] ?? null) !== null;
                }

                return true;
            })
            ->values();

        if ($candidates->isEmpty()) {
            return null;
        }

        $selected = $candidates
            ->sortByDesc(fn (array $candidate) => $this->scoreLocalPlantCandidate($candidate, $normalizedQuery, $localQuery))
            ->first();

        if (!is_array($selected) || empty($selected['plant_id'])) {
            return null;
        }

        $plant = Plant::query()
            ->with(['aliases', 'translations', 'synonyms'])
            ->find((int) $selected['plant_id']);

        if (!$plant) {
            return null;
        }

        return [
            'plant' => $plant,
            'display_name' => $selected['matched_display_name'] ?? null,
        ];
    }

    private function scoreLocalPlantCandidate(array $candidate, string $normalizedQuery, string $localQuery): int
    {
        $score = 0;

        if ($normalizedQuery !== '' && (($candidate['normalized_name'] ?? null) === $normalizedQuery)) {
            $score += 1000;
        }

        foreach ([
            $candidate['name'] ?? null,
            $candidate['latin_name'] ?? null,
            $candidate['matched_display_name'] ?? null,
        ] as $value) {
            if (!is_string($value) || trim($value) === '') {
                continue;
            }

            $normalizedValue = Plant::normalizeName($value);
            $localValue = PlantSynonym::normalizeLocalName($value);

            if ($normalizedQuery !== '' && $normalizedValue === $normalizedQuery) {
                $score += 900;
            }

            if ($localQuery !== '' && $localValue === $localQuery) {
                $score += 850;
            }

            if ($normalizedQuery !== '' && str_contains($normalizedValue, $normalizedQuery)) {
                $score += 300;
            }
        }

        return $score;
    }

    /**
     * @return array<int, string>
     */
    private function queryStringVariants(string $query): array
    {
        return collect([
            $this->normalizeLocalName($query),
            $this->normalizeLocalName(PlantNameNormalizer::transliterateSerbianToLatin($query)),
            $this->normalizeLocalName(PlantNameNormalizer::transliterateSerbianToCyrillic($query)),
            $this->normalizeLocalName(\Illuminate\Support\Str::of(
                PlantNameNormalizer::transliterateSerbianToLatin($query)
            )->ascii()->value()),
        ])->filter(fn (?string $value) => is_string($value) && $value !== '')
            ->values()
            ->all();
    }

    private function serializeLegacyProviderCandidate(
        string $query,
        array $match,
        ?string $synonymDisplayName = null,
    ): array {
        $normalizedCandidate = $this->normalizer->normalize(
            $this->getProviderName(),
            $match,
            null,
        );

        return [
            ...$normalizedCandidate,
            'id' => 0,
            'plant_id' => null,
            'result_source' => 'provider',
            'matched_display_name' => $this->resolveLegacyCandidateDisplayName(
                $query,
                $normalizedCandidate['name'] ?? null,
                $normalizedCandidate['latin_name'] ?? null,
                $synonymDisplayName,
            ),
        ];
    }

    private function resolveLegacyCandidateDisplayName(
        string $query,
        ?string $candidateName,
        ?string $latinName,
        ?string $synonymDisplayName = null,
    ): ?string {
        if ($synonymDisplayName) {
            return $synonymDisplayName;
        }

        $trimmedQuery = trim($query);
        $normalizedQuery = PlantSynonym::normalizeName($trimmedQuery);

        if ($normalizedQuery === '') {
            return null;
        }

        if (
            $normalizedQuery === PlantSynonym::normalizeName($candidateName)
            || $normalizedQuery === PlantSynonym::normalizeName($latinName)
        ) {
            return null;
        }

        return $this->prepareLocalDisplayName($trimmedQuery);
    }

    public function refreshPlantEnrichment(Plant $plant, array $context = []): ResolvedPlantResult
    {
        $queries = $this->resolveRefreshQueries($plant, $context);
        $searchTerm = $queries[0] ?? trim((string) (
            $context['display_name']
            ?? $context['matched_display_name']
            ?? $context['local_name']
            ?? $context['custom_name']
            ?? $plant->name
        ));

        return $this->resolveAndEnrichPlant($searchTerm, [
            ...$context,
            'latin_name' => $context['latin_name'] ?? $plant->latin_name,
            'name' => $context['name'] ?? $plant->name,
            'synonym_queries' => $queries,
        ], $plant)
            ?? new ResolvedPlantResult(
                $plant->fresh(),
                $this->resolvePlantResultSource($plant),
                $this->resolvePreferredDisplayName($searchTerm, $context, $plant),
                'Spoljni izvor trenutno nema dodatne podatke za ovu kulturu.',
            );
    }

    /**
     * @return array<int, string>
     */
    private function resolveRefreshQueries(Plant $plant, array $context = []): array
    {
        $plant->loadMissing(['synonyms', 'translations', 'aliases']);

        return collect([
            $context['latin_name'] ?? $plant->latin_name,
            $context['display_name'] ?? null,
            $context['matched_display_name'] ?? null,
            $context['local_name'] ?? null,
            $context['custom_name'] ?? null,
            $context['name'] ?? null,
            $plant->name,
            ...$plant->translations->pluck('name')->all(),
            ...$plant->aliases->pluck('alias')->all(),
            ...$plant->synonyms->pluck('display_name')->all(),
            ...$plant->synonyms->pluck('name')->all(),
        ])->filter(fn (mixed $value) => is_string($value) && trim($value) !== '')
            ->map(fn (string $value) => trim($value))
            ->unique(fn (string $value) => mb_strtolower($value))
            ->values()
            ->all();
    }

    private function resolvePreferredDisplayName(
        string $query,
        array $context = [],
        ?Plant $plant = null,
    ): ?string {
        $plant?->loadMissing(['synonyms', 'translations']);
        $fallbackDisplayName = $plant?->translations->firstWhere('is_primary', true)?->name
            ?: $plant?->synonyms
                ->pluck('display_name')
                ->first(fn (mixed $value) => is_string($value) && trim($value) !== '');
        $candidateDisplayName = $context['local_name']
            ?? $context['custom_name']
            ?? $context['display_name']
            ?? $context['matched_display_name']
            ?? ($query !== '' ? $query : $fallbackDisplayName);

        return $this->prepareLocalDisplayName(
            $candidateDisplayName,
            $plant,
        );
    }

    private function resolveAndRefreshExistingPlant(
        Plant $existingPlant,
        string $query,
        ?string $preferredDisplayName,
        array $context,
        ?array $localPlant = null,
    ): ResolvedPlantResult {
        $existingPlant->loadMissing(['synonyms', 'aliases', 'translations']);
        $existingPlant = $this->clearRejectedLegacyFallbackContent($existingPlant);
        $displayName = ($localPlant['display_name'] ?? null) ?: $preferredDisplayName;

        if ($localPlant && $localPlant['plant']->id !== $existingPlant->id) {
            $existingPlant = $this->applyCanonicalIdentityToExistingPlant(
                $existingPlant,
                $this->candidateFromPlant($localPlant['plant']),
                $displayName,
                false,
            );
        }

        $existingPlant = $this->resolveCanonicalIdentityForExistingPlant(
            $existingPlant,
            [
                'name' => $query !== '' ? $query : $existingPlant->name,
                'latin_name' => $existingPlant->latin_name,
                'local_name' => $displayName,
                'custom_name' => $displayName,
                'matched_display_name' => $displayName,
            ],
            $displayName,
            false,
        );

        $this->attachLocalNameSynonym(
            $existingPlant,
            $displayName,
            $existingPlant->latin_name,
            $existingPlant->enrichment_source === 'wikidata' || $existingPlant->source === 'wikidata'
                ? 'wikidata'
                : 'user',
        );

        $canonicalLatin = $this->normalizeLocalName($existingPlant->latin_name);

        if (!$canonicalLatin) {
            return new ResolvedPlantResult(
                $existingPlant->fresh(),
                $this->resolvePlantResultSource($existingPlant),
                $displayName,
                'Spoljni izvor trenutno nema dodatne podatke za ovu kulturu.',
            );
        }

        try {
            $result = $this->refreshPlantEnrichmentFromCanonicalIdentityWithFallback($existingPlant);

            return new ResolvedPlantResult(
                $result->plant->fresh(),
                $this->resolvePlantResultSource($result->plant),
                $displayName,
                $result->message,
            );
        } catch (ProviderUnavailableException|\DomainException $exception) {
            $existingPlant = $existingPlant->fresh();
            $this->recordEnrichmentFailure($existingPlant, $exception->getMessage(), false);

            return new ResolvedPlantResult(
                $existingPlant->fresh(),
                $this->resolvePlantResultSource($existingPlant),
                $displayName,
                $exception->getMessage(),
            );
        }
    }

    private function refreshPlantEnrichmentFromCanonicalIdentity(Plant $plant): ResolvedPlantResult
    {
        $plant = $this->applyValidationStatus($plant);
        $providerFailureMessage = null;

        if ($this->getProviderName() === 'perenual') {
            $status = $this->perenualStatusService->getStatus();
            if (($status['status'] ?? 'unavailable') !== 'available') {
                $message = 'Spoljni izvor trenutno nije dostupan. Kulturu možete dodati sada, a podatke osvežiti kasnije.';
                $this->recordEnrichmentFailure($plant, $message, true);

                throw new ProviderUnavailableException($message, 503);
            }
        }

        $canonicalLatin = $this->normalizeLocalName($plant->latin_name);

        if (!$canonicalLatin) {
            throw new \DomainException('Latinski identitet nije dostupan za osvežavanje podataka.');
        }

        try {
            $providerResult = $this->provider->searchPlantByName($canonicalLatin);

            if (!$providerResult) {
                $this->recordEnrichmentFailure($plant, 'Spoljni izvor trenutno nema dodatne podatke za ovu kulturu.', true);

                throw new \DomainException('Spoljni izvor trenutno nema dodatne podatke za ovu kulturu.');
            }

            $details = !empty($providerResult['id'])
                ? $this->provider->getPlantDetails((string) $providerResult['id'])
                : null;

            $normalizedPlant = $this->normalizer->normalize(
                $this->getProviderName(),
                $providerResult,
                $details,
            );

            if (!$this->providerResultMatchesCanonicalIdentity($plant, $normalizedPlant)) {
                $this->markPlantNeedsReview(
                    $plant,
                    $this->neutralReviewMessage(),
                );

                throw new \DomainException('Spoljni izvor trenutno nema pouzdano podudaranje za ovu kulturu.');
            }

            $refreshedPlant = $this->applyEnrichmentToPlant($plant, $normalizedPlant);
            $refreshedPlant = $this->hydrateReferenceFallbacks($refreshedPlant);

            return new ResolvedPlantResult(
                $refreshedPlant,
                'provider',
                null,
            );
        } catch (ProviderUnavailableException $exception) {
            $this->perenualStatusService->rememberUnavailable(
                $exception->statusCode(),
                $exception->getMessage(),
            );
            $this->recordEnrichmentFailure($plant, $exception->getMessage(), true);

            throw $exception;
        } catch (\DomainException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            $this->recordEnrichmentFailure(
                $plant,
                'Spoljni izvor trenutno nije dostupan. Kulturu možete dodati sada, a podatke osvežiti kasnije.',
                true,
            );

            throw new ProviderUnavailableException(
                'Spoljni izvor trenutno nije dostupan. Kulturu možete dodati sada, a podatke osvežiti kasnije.',
                503,
            );
        }
    }

    private function refreshPlantEnrichmentFromCanonicalIdentityWithFallback(Plant $plant): ResolvedPlantResult
    {
        $plant = $this->applyValidationStatus($plant);
        $canonicalLatin = $this->normalizeLocalName($plant->latin_name);

        if (!$canonicalLatin) {
            throw new \DomainException('Latinski identitet nije dostupan za osveÅ¾avanje podataka.');
        }

        $providerFailureMessage = null;

        if ($this->getProviderName() === 'perenual') {
            $status = $this->perenualStatusService->getStatus();

            if (($status['status'] ?? 'unavailable') !== 'available') {
                $providerFailureMessage = 'Spoljni izvor trenutno nije dostupan. Kulturu moÅ¾ete dodati sada, a podatke osveÅ¾iti kasnije.';
            }
        }

        try {
            if ($providerFailureMessage === null) {
                $providerResult = $this->provider->searchPlantByName($canonicalLatin);

                if (!$providerResult) {
                    $providerFailureMessage = 'Spoljni izvor trenutno nema dodatne podatke za ovu kulturu.';
                } else {
                    $details = !empty($providerResult['id'])
                        ? $this->provider->getPlantDetails((string) $providerResult['id'])
                        : null;
                    $normalizedPlant = $this->normalizer->normalize(
                        $this->getProviderName(),
                        $providerResult,
                        $details,
                    );

                    if (!$this->providerResultMatchesCanonicalIdentity($plant, $normalizedPlant)) {
                        $providerFailureMessage = 'Spoljni izvor trenutno nema pouzdano podudaranje za ovu kulturu.';
                    } else {
                        $plant = $this->applyEnrichmentToPlant($plant, $normalizedPlant);
                    }
                }
            }

            $refreshedPlant = $this->hydrateReferenceFallbacks($plant);

            if ($this->hasUsableFallbackContent($refreshedPlant)) {
                if ($providerFailureMessage !== null) {
                    $refreshedPlant->last_enrichment_error = null;
                    $refreshedPlant->enrichment_status = $this->resolveFallbackEnrichmentStatus($refreshedPlant);
                    $refreshedPlant->save();
                }

                return new ResolvedPlantResult(
                    $refreshedPlant->fresh(),
                    $providerFailureMessage === null ? 'provider' : $this->resolvePlantResultSource($refreshedPlant),
                    null,
                );
            }

            $message = $providerFailureMessage ?? 'Spoljni izvor trenutno nema dodatne podatke za ovu kulturu.';
            $this->recordEnrichmentFailure($refreshedPlant, $message, true);

            throw new \DomainException($message);
        } catch (ProviderUnavailableException $exception) {
            $this->perenualStatusService->rememberUnavailable(
                $exception->statusCode(),
                $exception->getMessage(),
            );
            $this->recordEnrichmentFailure($plant, $exception->getMessage(), true);

            throw $exception;
        } catch (\DomainException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            $this->recordEnrichmentFailure(
                $plant,
                'Spoljni izvor trenutno nije dostupan. Kulturu moÅ¾ete dodati sada, a podatke osveÅ¾iti kasnije.',
                true,
            );

            throw new ProviderUnavailableException(
                'Spoljni izvor trenutno nije dostupan. Kulturu moÅ¾ete dodati sada, a podatke osveÅ¾iti kasnije.',
                503,
            );
        }
    }

    private function importSelectedIdentityCandidate(array $attributes): ResolvedPlantResult
    {
        return ($attributes['source'] ?? null) === 'wikidata'
            ? $this->importSelectedWikidataCandidate($attributes)
            : $this->importSelectedProviderPlant($attributes);
    }

    private function importSelectedWikidataCandidate(array $attributes): ResolvedPlantResult
    {
        $latinName = $this->normalizeLocalName($attributes['latin_name'] ?? null)
            ?: $this->normalizeLocalName($attributes['name'] ?? null);
        $source = $attributes['source'] ?? 'wikidata';
        $enrichmentSource = $attributes['enrichment_source'] ?? ($source === 'wikidata' ? 'wikidata' : 'wikipedia');
        $localName = $this->prepareLocalDisplayName(
            $attributes['local_name']
                ?? $attributes['custom_name']
                ?? $attributes['matched_display_name']
                ?? null,
        );

        $plant = $this->saveNormalizedPlant([
            'name' => $latinName ?: trim((string) ($attributes['name'] ?? '')),
            'latin_name' => $latinName,
            'description' => $attributes['description'] ?? null,
            'image_url' => $attributes['image_url'] ?? null,
            'reference_url' => $attributes['wikipedia_url'] ?? $attributes['source_url'] ?? null,
            'source' => $source,
            'external_id' => $attributes['external_id'] ?? null,
            'enrichment_status' => 'basic',
            'enrichment_source' => $enrichmentSource,
        ]);

        $aliasSource = $source === 'wikidata' ? 'wikidata' : 'wikipedia';
        $this->attachLocalNameSynonym($plant, $localName, $latinName ?: $plant->latin_name, $aliasSource);
        $this->attachKnownIdentityAliases(
            $plant,
            $attributes['known_local_aliases'] ?? [],
            $latinName ?: $plant->latin_name,
        );
        $this->syncCanonicalSynonymSearchNames($plant, $latinName ?: $plant->latin_name);
        $plant = $this->hydrateReferenceFallbacks($plant, $attributes);

        $message = null;

        try {
            $plant = $this->refreshPlantEnrichmentFromCanonicalIdentityWithFallback($plant)->plant;
        } catch (ProviderUnavailableException|\DomainException $exception) {
            $message = $exception->getMessage();
            $this->recordEnrichmentFailure($plant, $exception->getMessage(), false);
            $plant = $plant->fresh();
        }

        return new ResolvedPlantResult(
            $plant,
            'wikidata',
            $localName,
            $message,
        );
    }

    private function importSelectedProviderPlant(array $attributes): ResolvedPlantResult
    {
        $providerName = $this->getProviderName();
        $externalId = (string) $attributes['external_id'];
        $localName = $this->prepareLocalDisplayName(
            $attributes['local_name']
                ?? $attributes['custom_name']
                ?? $attributes['matched_display_name']
                ?? null,
        );

        $searchPayload = [
            'id' => $externalId,
            'common_name' => $attributes['plant_name'] ?? $attributes['name'] ?? null,
            'scientific_name' => !empty($attributes['latin_name']) ? [$attributes['latin_name']] : [],
            'type' => $attributes['category'] ?? null,
            'description' => $attributes['description'] ?? null,
            'sunlight' => $attributes['sun_requirement'] ?? null,
            'watering' => $attributes['water_requirement'] ?? null,
            'soil' => $attributes['soil_preference'] ?? null,
            'family' => $attributes['rotation_family'] ?? null,
            'sowing_months' => $attributes['sowing_months'] ?? null,
            'harvest_months' => $attributes['harvest_months'] ?? null,
            'harvest_timing' => $attributes['harvest_timing'] ?? null,
            'common_pests' => $attributes['common_pests'] ?? null,
            'common_diseases' => $attributes['common_diseases'] ?? null,
            'fertilization_notes' => $attributes['fertilization_notes'] ?? null,
            'companion_good' => $attributes['companion_good'] ?? null,
            'companion_bad' => $attributes['companion_bad'] ?? null,
        ];

        $details = $this->provider->getPlantDetails($externalId);
        $normalizedPlant = $this->normalizer->normalize(
            $providerName,
            $searchPayload,
            $details,
        );
        $savedPlant = $this->saveNormalizedPlant($normalizedPlant);
        $savedPlant = $this->applyEnrichmentToPlant($savedPlant, $normalizedPlant);

        $this->attachLocalNameSynonym(
            $savedPlant,
            $localName,
            $attributes['latin_name'] ?? $savedPlant->latin_name,
        );

        return new ResolvedPlantResult(
            $savedPlant,
            'provider',
            $localName,
        );
    }

    private function applyEnrichmentToPlant(Plant $plant, array $attributes): Plant
    {
        $enrichmentFields = [
            'description',
            'category',
            'sun_requirement',
            'water_requirement',
            'soil_preference',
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
            'image_url',
            'reference_url',
        ];

        foreach ($enrichmentFields as $field) {
            $value = $attributes[$field] ?? null;

            if ($value === null || $value === '' || $value === []) {
                continue;
            }

            $plant->{$field} = $value;
        }

        if (!$plant->external_id && !empty($attributes['external_id']) && $plant->source === $this->getProviderName()) {
            $plant->external_id = (string) $attributes['external_id'];
        }

        $plant->enrichment_source = $this->getProviderName();
        $plant->last_enriched_at = now();
        $plant->last_enrichment_error = null;
        $plant->enrichment_status = $this->resolveEnrichmentStatus($plant);
        $plant->save();

        return $plant->fresh();
    }

    private function recordEnrichmentFailure(Plant $plant, string $message, bool $markFailed): void
    {
        $plant->last_enrichment_error = $message;

        if (($plant->validation_status ?? 'pending') === 'needs_review') {
            $plant->enrichment_status = $this->resolveFallbackEnrichmentStatus($plant);
            $plant->enrichment_source = $plant->enrichment_source ?: 'wikidata';
        } elseif ($this->hasCanonicalIdentity($plant)) {
            $plant->enrichment_status = $this->resolveFallbackEnrichmentStatus($plant);
            $plant->enrichment_source = $plant->enrichment_source ?: 'wikidata';
        } elseif ($markFailed && in_array($plant->enrichment_status, [null, '', 'basic'], true)) {
            $plant->enrichment_status = 'failed';
        } elseif (!$plant->enrichment_status) {
            $plant->enrichment_status = $this->resolveEnrichmentStatus($plant);
        }

        $plant->save();
    }

    private function hydrateReferenceFallbacks(Plant $plant, array $context = []): Plant
    {
        if (!$this->canUseWikipediaFallback($plant, $context)) {
            return $plant;
        }
        $summary = $this->wikipediaSummaryService->fetchForPlant(
            $context['wikipedia_url'] ?? $context['reference_url'] ?? $plant->reference_url,
            $context['latin_name'] ?? $plant->latin_name,
            $context['name'] ?? $plant->name,
        );

        if (!$summary) {
            return $plant;
        }

        $updates = [];

        if (!$plant->image_url && !empty($summary['image_url'])) {
            $updates['image_url'] = $summary['image_url'];
        }

        if (!$plant->reference_url && !empty($summary['reference_url'])) {
            $updates['reference_url'] = $summary['reference_url'];
        }

        if (
            (!is_string($plant->description) || trim($plant->description) === '' || $this->descriptionLooksGeneric($plant->description))
            && !empty($summary['description'])
        ) {
            $updates['description'] = $summary['description'];
        }

        if ($updates === []) {
            return $plant;
        }

        $plant->fill($updates);

        if (!$plant->enrichment_status || $plant->enrichment_status === 'failed') {
            $plant->enrichment_status = $this->resolveEnrichmentStatus($plant);
        }

        $plant->save();

        return $plant->fresh();
    }

    private function hasUsableFallbackContent(Plant $plant): bool
    {
        return collect([
            $plant->description,
            $plant->image_url,
            $plant->reference_url,
        ])->contains(fn (mixed $value) => is_string($value) && trim($value) !== '');
    }

    private function descriptionLooksGeneric(?string $description): bool
    {
        if (!is_string($description) || trim($description) === '') {
            return true;
        }

        $normalized = mb_strtolower(trim($description));

        foreach ([
            'species of plant',
            'plant species',
            'species of flowering plant',
            'taxon',
            'vrsta biljke',
            'biljna vrsta',
        ] as $genericDescription) {
            if ($normalized === $genericDescription) {
                return true;
            }
        }

        return false;
    }

    private function resolveEnrichmentStatus(Plant $plant): string
    {
        $filled = collect([
            $plant->description,
            $plant->sun_requirement,
            $plant->water_requirement,
            $plant->soil_preference,
            $plant->rotation_family,
            $plant->harvest_timing,
            $plant->fertilization_notes,
            $plant->care_notes,
            $plant->companion_good,
            $plant->companion_bad,
            $plant->common_pests,
            $plant->common_diseases,
            $plant->sowing_months,
            $plant->harvest_months,
        ])->filter(function (mixed $value) {
            if (is_array($value)) {
                return $value !== [];
            }

            return $value !== null && $value !== '';
        })->count();

        if ($filled >= 6) {
            return 'full';
        }

        if ($filled >= 2) {
            return 'partial';
        }

        return 'basic';
    }

    private function resolveCanonicalIdentityResult(array $attributes, ?string $preferredDisplayName = null): ?ResolvedPlantResult
    {
        $candidate = $this->resolveCanonicalIdentityCandidate($attributes);

        if (!$candidate) {
            return null;
        }

        return $this->importSelectedWikidataCandidate([
            ...$candidate,
            'local_name' => $attributes['local_name'] ?? $preferredDisplayName,
            'custom_name' => $attributes['custom_name'] ?? $preferredDisplayName,
            'matched_display_name' => $attributes['matched_display_name'] ?? $preferredDisplayName,
        ]);
    }

    private function resolveCanonicalIdentityForExistingPlant(
        Plant $plant,
        array $attributes,
        ?string $preferredDisplayName = null,
        bool $attemptProviderEnrichment = true,
    ): Plant {
        if ($this->normalizeLocalName($plant->latin_name) !== null) {
            $this->syncCanonicalSynonymSearchNames($plant, $plant->latin_name);
            return $this->applyValidationStatus($plant, null, false);
        }

        $plant = $this->clearRejectedLegacyFallbackContent($plant);
        $synonymQueries = $this->extractCanonicalQueriesFromPlant($plant, $attributes);

        $candidate = $this->resolveCanonicalIdentityCandidate([
            ...$attributes,
            'name' => $attributes['name'] ?? $plant->name,
            'local_name' => $attributes['local_name'] ?? $preferredDisplayName,
            'matched_display_name' => $attributes['matched_display_name'] ?? $preferredDisplayName,
            'synonym_queries' => $synonymQueries,
        ]);

        if (!$candidate) {
            $localCanonicalResult = $this->resolveLocalSearchResultByQueries($synonymQueries);

            if (
                $localCanonicalResult
                && $localCanonicalResult->plant->id !== $plant->id
                && $this->normalizeLocalName($localCanonicalResult->plant->latin_name) !== null
            ) {
                return $this->applyCanonicalIdentityToExistingPlant(
                    $plant,
                    $this->candidateFromPlant($localCanonicalResult->plant),
                    $preferredDisplayName ?: $localCanonicalResult->displayName,
                    $attemptProviderEnrichment,
                );
            }

            return $plant;
        }

        return $this->applyCanonicalIdentityToExistingPlant(
            $plant,
            $candidate,
            $preferredDisplayName,
            $attemptProviderEnrichment,
        );
    }

    private function resolveCanonicalIdentityCandidate(array $attributes): ?array
    {
        $queries = collect([
            $attributes['latin_name'] ?? null,
            $attributes['name'] ?? null,
            $attributes['plant_name'] ?? null,
            $attributes['local_name'] ?? null,
            $attributes['custom_name'] ?? null,
            $attributes['matched_display_name'] ?? null,
            ...($attributes['synonym_queries'] ?? []),
        ])->filter(fn (mixed $value) => is_string($value) && trim($value) !== '')
            ->map(fn (string $value) => trim($value))
            ->unique()
            ->values()
            ->all();

        return $this->discoverExternalIdentityCandidates($queries)[0] ?? null;
    }

    /**
     * @param array<int, string> $queries
     * @return array<int, array<string, mixed>>
     */
    private function discoverExternalIdentityCandidates(array $queries): array
    {
        $candidates = [];

        foreach ($queries as $query) {
            if (!is_string($query) || trim($query) === '') {
                continue;
            }

            try {
                $wikidataCandidates = $this->wikidataResolver->searchCandidates($query);
            } catch (\Throwable $exception) {
                Log::warning('Wikidata canonical identity resolution failed.', [
                    'query' => $query,
                    'message' => $exception->getMessage(),
                ]);
                $wikidataCandidates = [];
            }

            if ($wikidataCandidates !== []) {
                $candidates = [...$candidates, ...$wikidataCandidates];
                continue;
            }

            $wikipediaCandidate = $this->resolveCandidateViaWikipedia($query);

            if ($wikipediaCandidate) {
                $candidates[] = $wikipediaCandidate;
            }
        }

        return collect($candidates)
            ->filter(fn (mixed $candidate) => is_array($candidate) && !empty($candidate['latin_name']))
            ->map(fn (array $candidate) => $this->hydrateIdentityCandidateMedia($candidate))
            ->unique(fn (array $candidate) => (string) ($candidate['external_id'] ?? $candidate['latin_name'] ?? ''))
            ->values()
            ->all();
    }

    private function resolveCandidateViaWikipedia(string $query): ?array
    {
        try {
            $identity = $this->wikipediaSummaryService->resolvePlantIdentity($query, ['sr', 'en', 'hr']);
        } catch (\Throwable $exception) {
            Log::warning('Wikipedia identity resolution failed.', [
                'query' => $query,
                'message' => $exception->getMessage(),
            ]);

            return null;
        }

        if (!$identity) {
            return null;
        }

        if (!empty($identity['wikidata_id'])) {
            try {
                $candidate = $this->wikidataResolver->resolveCandidateByEntityId(
                    (string) $identity['wikidata_id'],
                    $query,
                    $identity['locale'] ?? 'sr',
                );
            } catch (\Throwable $exception) {
                Log::warning('Wikidata entity resolution from Wikipedia failed.', [
                    'query' => $query,
                    'wikidata_id' => $identity['wikidata_id'],
                    'message' => $exception->getMessage(),
                ]);
                $candidate = null;
            }

            if ($candidate) {
                $candidate['description'] = $candidate['description'] ?? $identity['description'] ?? null;
                $candidate['source_url'] = $candidate['source_url'] ?? $identity['reference_url'] ?? null;
                $candidate['wikipedia_url'] = $candidate['wikipedia_url'] ?? $identity['reference_url'] ?? null;

                return $candidate;
            }
        }

        $latinName = $this->normalizeLocalName($identity['latin_name'] ?? null);

        if (!$latinName) {
            return null;
        }

        $title = $identity['title'] ?? null;
        $queryLookupKey = PlantNameNormalizer::normalizeSerbianLookup($query);
        $titleLookupKey = PlantNameNormalizer::normalizeSerbianLookup($title);
        $preferredDisplaySource = $queryLookupKey !== '' && $queryLookupKey === $titleLookupKey
            ? $query
            : ($title ?: $query);
        $matchedDisplayName = $this->prepareLocalDisplayName($preferredDisplaySource)
            ?: $this->prepareLocalDisplayName($query);

        return [
            'id' => 0,
            'plant_id' => null,
            'name' => $latinName,
            'latin_name' => $latinName,
            'description' => $identity['description'] ?? null,
            'known_local_aliases' => array_values(array_filter([
                $query,
                $identity['title'] ?? null,
            ], fn (mixed $value) => is_string($value) && trim($value) !== '')),
            'matched_display_name' => $matchedDisplayName,
            'source' => 'wikipedia',
            'result_source' => 'wikidata',
            'external_id' => $identity['wikidata_id'] ?? null,
            'source_url' => $identity['reference_url'] ?? null,
            'wikipedia_url' => $identity['reference_url'] ?? null,
            'image_url' => $identity['image_url'] ?? null,
            'is_plant_entity' => true,
        ];
    }

    /**
     * @param array<string, mixed> $candidate
     * @return array<string, mixed>
     */
    private function hydrateIdentityCandidateMedia(array $candidate, ?Plant $plant = null): array
    {
        if (!empty($candidate['image_url'])) {
            return $candidate;
        }

        $externalId = is_string($candidate['external_id'] ?? null) ? trim((string) $candidate['external_id']) : '';

        if ($externalId !== '' && str_starts_with($externalId, 'Q')) {
            try {
                $wikidataCandidate = $this->wikidataResolver->resolveCandidateByEntityId(
                    $externalId,
                    $candidate['matched_display_name'] ?? $candidate['name'] ?? $candidate['latin_name'] ?? $externalId,
                    'sr',
                );
            } catch (\Throwable $exception) {
                Log::warning('Wikidata candidate image hydration failed.', [
                    'external_id' => $externalId,
                    'message' => $exception->getMessage(),
                ]);
                $wikidataCandidate = null;
            }

            if (is_array($wikidataCandidate)) {
                $candidate['image_url'] = $wikidataCandidate['image_url'] ?? $candidate['image_url'] ?? null;
                $candidate['wikipedia_url'] = $candidate['wikipedia_url'] ?? $wikidataCandidate['wikipedia_url'] ?? null;
                $candidate['source_url'] = $candidate['source_url'] ?? $wikidataCandidate['source_url'] ?? null;
            }
        }

        if (!empty($candidate['image_url'])) {
            $this->persistCandidateImageIfSafe($candidate, $plant);

            return $candidate;
        }

        try {
            $summary = $this->wikipediaSummaryService->fetchForPlant(
                $candidate['wikipedia_url'] ?? $candidate['source_url'] ?? null,
                $candidate['latin_name'] ?? null,
                $candidate['matched_display_name'] ?? $candidate['name'] ?? null,
            );
        } catch (\Throwable $exception) {
            Log::warning('Wikipedia candidate media hydration failed.', [
                'latin_name' => $candidate['latin_name'] ?? null,
                'message' => $exception->getMessage(),
            ]);

            return $candidate;
        }

        if (!is_array($summary)) {
            return $candidate;
        }

        $candidate['image_url'] = $candidate['image_url'] ?? $summary['image_url'] ?? null;
        $candidate['wikipedia_url'] = $candidate['wikipedia_url'] ?? $summary['reference_url'] ?? null;
        $candidate['source_url'] = $candidate['source_url'] ?? $summary['reference_url'] ?? null;
        $this->persistCandidateImageIfSafe($candidate, $plant);

        return $candidate;
    }

    /**
     * @param array<string, mixed> $candidate
     */
    private function persistCandidateImageIfSafe(array $candidate, ?Plant $plant = null): void
    {
        $imageUrl = is_string($candidate['image_url'] ?? null)
            ? trim((string) $candidate['image_url'])
            : null;

        if ($imageUrl === null || $imageUrl === '') {
            return;
        }

        if (!$plant && !empty($candidate['plant_id'])) {
            $plant = Plant::query()->find((int) $candidate['plant_id']);
        }

        if (!$plant || !empty($plant->image_url)) {
            return;
        }

        $referenceUrl = is_string($candidate['wikipedia_url'] ?? null)
            ? trim((string) $candidate['wikipedia_url'])
            : (is_string($candidate['source_url'] ?? null) ? trim((string) $candidate['source_url']) : null);

        $updates = ['image_url' => $imageUrl];

        if ($referenceUrl && !$plant->reference_url) {
            $updates['reference_url'] = $referenceUrl;
        }

        $plant->fill($updates);

        if ($plant->isDirty()) {
            $plant->save();
        }
    }

    private function extractCanonicalQueriesFromPlant(Plant $plant, array $attributes = []): array
    {
        $plant->loadMissing(['synonyms', 'aliases', 'translations']);

        return collect([
            $attributes['latin_name'] ?? null,
            $attributes['name'] ?? null,
            $attributes['plant_name'] ?? null,
            $attributes['local_name'] ?? null,
            $attributes['custom_name'] ?? null,
            $attributes['matched_display_name'] ?? null,
            $plant->name,
            $plant->latin_name,
            $plant->normalized_name,
            ...$plant->translations->pluck('name')->all(),
            ...$plant->aliases->pluck('alias')->all(),
            ...$plant->aliases->pluck('normalized_alias')->all(),
            ...$plant->synonyms->pluck('display_name')->all(),
            ...$plant->synonyms->pluck('local_name')->all(),
            ...$plant->synonyms->pluck('search_name')->all(),
            ...$plant->synonyms->pluck('provider_search_name')->all(),
        ])->filter(fn (mixed $value) => is_string($value) && trim($value) !== '')
            ->map(fn (string $value) => trim($value))
            ->unique()
            ->values()
            ->all();
    }

    private function candidateFromPlant(Plant $plant): array
    {
        $plant->loadMissing(['aliases', 'translations', 'synonyms']);

        return [
            'name' => $plant->latin_name ?: $plant->name,
            'latin_name' => $plant->latin_name ?: $plant->name,
            'description' => $plant->description,
            'image_url' => $plant->image_url,
            'wikipedia_url' => $plant->reference_url,
            'source_url' => $plant->reference_url,
            'source' => $plant->source,
            'external_id' => $plant->external_id,
            'enrichment_source' => $plant->enrichment_source,
            'enrichment_status' => $plant->enrichment_status,
            'known_local_aliases' => collect([
                ...$plant->translations->pluck('name')->all(),
                ...$plant->aliases->pluck('alias')->all(),
                ...$plant->synonyms->pluck('display_name')->all(),
                ...$plant->synonyms->pluck('local_name')->all(),
            ])->filter(fn (mixed $value) => is_string($value) && trim($value) !== '')
                ->map(fn (string $value) => trim($value))
                ->unique()
                ->values()
                ->all(),
        ];
    }

    private function applyCanonicalIdentityToExistingPlant(
        Plant $plant,
        array $candidate,
        ?string $preferredDisplayName = null,
        bool $attemptProviderEnrichment = true,
    ): Plant {
        $plant = $this->clearRejectedLegacyFallbackContent($plant);
        $latinName = $this->normalizeLocalName($candidate['latin_name'] ?? null)
            ?: $this->normalizeLocalName($candidate['name'] ?? null);
        $referenceUrl = $candidate['wikipedia_url'] ?? $candidate['source_url'] ?? null;
        $latinNameBeforeSave = $plant->latin_name;

        $plant->fill([
            'name' => $latinName ?: $plant->name,
            'latin_name' => $latinName,
            'description' => $candidate['description'] ?? $plant->description,
            'image_url' => $candidate['image_url'] ?? $plant->image_url,
            'reference_url' => $referenceUrl ?: $plant->reference_url,
            'source' => $candidate['source'] ?? $plant->source ?: 'wikidata',
            'external_id' => $candidate['external_id'] ?? $plant->external_id,
            'enrichment_source' => $candidate['enrichment_source'] ?? 'wikidata',
            'validation_status' => $plant->validation_status ?: 'pending',
            'last_enrichment_error' => null,
        ]);
        $plant->save();
        $freshPlant = $this->applyValidationStatus($plant, $latinNameBeforeSave, false);

        $plant = $freshPlant ?? $plant;
        $this->attachLocalNameSynonym($plant, $preferredDisplayName, $latinName ?: $plant->latin_name, 'wikidata');
        $this->attachKnownIdentityAliases(
            $plant,
            $candidate['known_local_aliases'] ?? [],
            $latinName ?: $plant->latin_name,
        );
        $this->syncCanonicalSynonymSearchNames($plant, $latinName ?: $plant->latin_name);

        if (($plant->validation_status ?? 'pending') === 'needs_review') {
            return $this->markPlantNeedsReview($plant, $this->neutralReviewMessage());
        }

        $plant = $this->hydrateReferenceFallbacks($plant, $candidate);

        if (!$attemptProviderEnrichment) {
            return $plant;
        }

        try {
            return $this->refreshPlantEnrichmentFromCanonicalIdentityWithFallback($plant)->plant;
        } catch (ProviderUnavailableException|\DomainException $exception) {
            $this->recordEnrichmentFailure($plant, $exception->getMessage(), false);

            return $plant->fresh();
        }
    }

    private function clearRejectedLegacyFallbackContent(Plant $plant): Plant
    {
        if (!$this->shouldClearRejectedLegacyFallbackContent($plant)) {
            return $plant;
        }

        $plant->fill([
            'description' => null,
            'image_url' => null,
            'reference_url' => null,
        ]);
        $plant->save();

        return $plant->fresh();
    }

    private function shouldClearRejectedLegacyFallbackContent(Plant $plant): bool
    {
        if ($this->hasCanonicalIdentity($plant)) {
            return false;
        }

        $description = mb_strtolower(trim((string) $plant->description));
        $referenceUrl = mb_strtolower(trim((string) $plant->reference_url));

        if ($referenceUrl !== '' && preg_match('/\/wiki\/.*\b(island|river|village|town|city|municipality|district)\b/i', $referenceUrl)) {
            return true;
        }

        foreach ([
            ' island ',
            ' island,',
            ' island.',
            ' river ',
            ' village ',
            ' town ',
            ' city ',
            ' municipality ',
            ' district ',
        ] as $blockedPhrase) {
            if (str_contains(' ' . $description . ' ', $blockedPhrase)) {
                return true;
            }
        }

        return false;
    }

    private function attachKnownIdentityAliases(Plant $plant, array $aliases, ?string $latinName = null): void
    {
        foreach ($aliases as $alias) {
            if (!is_string($alias) || trim($alias) === '') {
                continue;
            }

            $normalizedLocalName = PlantSynonym::normalizeName($alias);
            $storedLocalName = PlantSynonym::normalizeLocalName($alias);

            if (
                $normalizedLocalName === ''
                || $normalizedLocalName === PlantSynonym::normalizeName($plant->name)
                || ($latinName && $normalizedLocalName === PlantSynonym::normalizeName($latinName))
            ) {
                continue;
            }

            $synonym = PlantSynonym::query()->firstOrNew([
                'local_name' => $storedLocalName,
                'search_name' => $normalizedLocalName,
            ]);
            $synonym->fill([
                'plant_id' => $plant->id,
                'provider_search_name' => PlantSynonym::normalizeName($latinName ?: $plant->latin_name ?: $plant->name),
                'display_name' => $this->prepareLocalDisplayName($alias, $plant),
                'alias_type' => 'common_name',
                'source' => 'wikidata',
            ]);
            $synonym->save();
            $this->upsertPlantAlias(
                $plant,
                $this->prepareLocalDisplayName($alias, $plant) ?: $alias,
                'sr',
                'wikidata',
            );
        }
    }

    private function upsertPlantTranslation(
        Plant $plant,
        ?string $name,
        string $locale = 'sr',
        bool $isPrimary = false,
    ): void {
        $normalizedName = $this->normalizeLocalName($name);

        if ($normalizedName === null) {
            return;
        }

        if ($isPrimary) {
            $plant->translations()
                ->where('locale', $locale)
                ->update(['is_primary' => false]);
        }

        $plant->translations()->updateOrCreate(
            ['locale' => $locale],
            [
                'name' => PlantSynonym::normalizeDisplayName($name) ?: $normalizedName,
                'is_primary' => $isPrimary,
            ],
        );
    }

    private function upsertPlantAlias(
        Plant $plant,
        ?string $alias,
        string $locale = 'sr',
        ?string $source = null,
    ): void {
        $normalizedAlias = Plant::normalizeName($alias);

        if ($normalizedAlias === '') {
            return;
        }

        $plant->aliases()->updateOrCreate(
            [
                'locale' => $locale,
                'normalized_alias' => $normalizedAlias,
            ],
            [
                'alias' => PlantSynonym::normalizeDisplayName($alias) ?: trim((string) $alias),
                'source' => $source,
            ],
        );
    }

    private function resolvePlantResultSource(Plant $plant): string
    {
        if (
            $plant->source === 'wikidata'
            || $plant->enrichment_source === 'wikidata'
            || $this->hasCanonicalIdentity($plant)
        ) {
            return 'wikidata';
        }

        if ($plant->source === 'manual') {
            return 'manual';
        }

        if (
            $plant->source === $this->getProviderName()
            || $plant->enrichment_source === $this->getProviderName()
        ) {
            return 'provider';
        }

        return 'local';
    }

    private function hasCanonicalIdentity(Plant $plant): bool
    {
        $latinName = $this->normalizeLocalName($plant->latin_name);

        return $latinName !== null
            && (
                $this->looksLikeBotanicalIdentity($latinName)
                || ($plant->external_id && str_starts_with((string) $plant->external_id, 'Q'))
                || $plant->source === 'wikidata'
                || $plant->enrichment_source === 'wikidata'
                || ($plant->reference_url && str_contains((string) $plant->reference_url, 'wikipedia.org'))
            );
    }

    private function resolveFallbackEnrichmentStatus(Plant $plant): string
    {
        $hasFallbackContent = collect([
            $plant->description,
            $plant->image_url,
            $plant->reference_url,
        ])->filter(fn (mixed $value) => is_string($value) && trim($value) !== '')
            ->isNotEmpty();

        return $hasFallbackContent ? 'enriched_from_fallback' : 'partially_enriched';
    }

    private function providerResultMatchesCanonicalIdentity(Plant $plant, array $normalizedPlant): bool
    {
        $canonicalLatin = Plant::normalizeName($plant->latin_name);
        $providerLatin = Plant::normalizeName($normalizedPlant['latin_name'] ?? null);

        if ($canonicalLatin === '') {
            return false;
        }

        if ($providerLatin === '') {
            return false;
        }

        return $providerLatin === $canonicalLatin;
    }

    private function resolveCanonicalIdentityStatus(Plant $plant): string
    {
        if (($plant->validation_status ?? 'pending') === 'needs_review') {
            return 'partially_enriched';
        }

        if ($this->hasCanonicalIdentity($plant)) {
            return $this->resolveFallbackEnrichmentStatus($plant);
        }

        return 'partially_enriched';
    }

    private function applyValidationStatus(
        Plant $plant,
        ?string $previousLatinName = null,
        bool $persistMessage = true,
    ): Plant {
        $latinName = $this->normalizeLocalName($plant->latin_name);
        $result = $this->gbifTaxonomyValidator->validate($latinName);
        $status = $result['status'] ?? 'pending';
        $reasons = is_array($result['reasons'] ?? null) ? $result['reasons'] : [];

        if (
            $previousLatinName
            && $latinName
            && Plant::normalizeName($previousLatinName) !== Plant::normalizeName($latinName)
        ) {
            $status = 'needs_review';
            $reasons[] = 'canonical_identity_changed';
        }

        $plant->validation_status = $status;

        if ($status === 'needs_review' && $persistMessage) {
            $plant->last_enrichment_error = $this->neutralReviewMessage();
        } elseif ($status === 'verified' && $plant->last_enrichment_error === $this->neutralReviewMessage()) {
            $plant->last_enrichment_error = null;
        }

        $plant->enrichment_status = $this->resolveCanonicalIdentityStatus($plant);
        $plant->save();

        return $plant->fresh();
    }

    private function markPlantNeedsReview(Plant $plant, string $message): Plant
    {
        $plant->validation_status = 'needs_review';
        $plant->last_enrichment_error = $message;
        $plant->enrichment_status = 'partially_enriched';
        $plant->save();

        return $plant->fresh();
    }

    private function canUseWikipediaFallback(Plant $plant, array $context = []): bool
    {
        if (($plant->validation_status ?? 'pending') === 'needs_review') {
            return false;
        }

        if (array_key_exists('is_plant_entity', $context) && $context['is_plant_entity'] === false) {
            return false;
        }

        if (($context['is_plant_entity'] ?? null) === true) {
            return true;
        }

        if ($this->hasCanonicalIdentity($plant)) {
            return true;
        }

        return $this->looksLikeBotanicalIdentity($context['latin_name'] ?? $plant->latin_name)
            || $this->looksLikePlantReferenceUrl($context['reference_url'] ?? $context['wikipedia_url'] ?? $plant->reference_url);
    }

    private function looksLikeBotanicalIdentity(?string $value): bool
    {
        if (!is_string($value) || trim($value) === '') {
            return false;
        }

        return (bool) preg_match('/^[A-Z][a-z-]+(?:\s+[a-z][a-z-]+){1,3}$/', trim($value));
    }

    private function looksLikePlantReferenceUrl(?string $url): bool
    {
        if (!is_string($url) || trim($url) === '') {
            return false;
        }

        $normalizedUrl = strtolower($url);

        return str_contains($normalizedUrl, 'wikipedia.org/wiki/')
            && !preg_match('/\/wiki\/(island|river|village|town|city|municipality|district)\b/i', $normalizedUrl);
    }

}




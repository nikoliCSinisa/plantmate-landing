<?php

namespace App\Services\Plants;

use App\Models\GardenPlantLibrary;
use App\Models\Plant;
use App\Models\PlantSynonym;
use Illuminate\Support\Facades\Log;

class PlantImportService
{
    public function __construct(
        private readonly PlantProviderInterface $provider,
        private readonly PlantNormalizer $normalizer,
    ) {
    }

    public function searchOrImportPlantByName(string $query): ?Plant
    {
        return $this->resolveSearchResultByName($query)?->plant;
    }

    public function resolveSearchResultByName(string $query): ?ResolvedPlantResult
    {
        $normalizedQuery = Plant::normalizeName($query);

        if ($normalizedQuery === '') {
            return null;
        }

        $localPlant = $this->findLocalPlantByName($query);

        if ($localPlant) {
            $resultSource = $localPlant->source === 'manual' ? 'manual' : 'local';

            Log::info('Plant lookup resolved from local database.', [
                'query' => trim($query),
                'plant_id' => $localPlant->id,
                'result_source' => $resultSource,
            ]);

            return new ResolvedPlantResult($localPlant, $resultSource);
        }

        try {
            $synonymResult = $this->resolveProviderSearchQuery($query);
            $providerResult = $this->provider->searchPlantByName($synonymResult->providerQuery);

            if (!$providerResult) {
                return null;
            }

            $externalId = $providerResult['id'] ?? null;
            $providerName = $this->getProviderName();
            $details = $externalId
                ? $this->provider->getPlantDetails($externalId)
                : null;
            $normalizedPlant = $this->normalizer->normalize(
                $providerName,
                $providerResult,
                $details,
            );
            $normalizedPlant = $this->applySynonymDisplayName($normalizedPlant, $synonymResult->synonym);

            $savedPlant = $this->saveNormalizedPlant($normalizedPlant);

            Log::info('Plant imported from provider.', [
                'query' => trim($query),
                'provider_query' => $synonymResult->providerQuery,
                'plant_id' => $savedPlant->id,
                'provider' => $providerName,
                'result_source' => 'provider',
            ]);

            return new ResolvedPlantResult($savedPlant, 'provider');
        } catch (\Throwable $exception) {
            Log::warning('Plant provider lookup failed.', [
                'query' => $query,
                'provider_query' => $synonymResult->providerQuery ?? trim($query),
                'provider' => $this->getProviderName(),
                'message' => $exception->getMessage(),
            ]);

            return null;
        }
    }

    public function findLocalPlantByName(string $query): ?Plant
    {
        $normalizedQuery = Plant::normalizeName($query);

        if ($normalizedQuery === '') {
            return null;
        }

        return Plant::query()
            ->where('normalized_name', $normalizedQuery)
            ->orWhereRaw('LOWER(name) = ?', [$normalizedQuery])
            ->orWhereRaw('LOWER(latin_name) = ?', [$normalizedQuery])
            ->first();
    }

    public function createManualPlant(array $attributes): Plant
    {
        $normalizedAttributes = $this->normalizer->normalizeManual($attributes);

        $plant = $this->saveNormalizedPlant($normalizedAttributes);

        Log::info('Plant created manually.', [
            'name' => $plant->name,
            'plant_id' => $plant->id,
            'result_source' => 'manual',
        ]);

        return $plant;
    }

    public function resolvePlantForLibrary(array $attributes): Plant
    {
        return $this->resolvePlantForLibraryResult($attributes)->plant;
    }

    public function resolvePlantForLibraryResult(array $attributes): ResolvedPlantResult
    {
        if (!empty($attributes['plant_id'])) {
            $plant = Plant::findOrFail($attributes['plant_id']);

            return new ResolvedPlantResult(
                $plant,
                $plant->source === 'manual' ? 'manual' : 'local',
            );
        }

        $plantName = (string) ($attributes['plant_name'] ?? $attributes['name'] ?? '');
        $plantResult = $this->resolveSearchResultByName($plantName);

        if ($plantResult) {
            return $plantResult;
        }

        $manualPlant = $this->createManualPlant([
            'name' => $plantName,
            'latin_name' => $attributes['latin_name'] ?? null,
            'category' => $attributes['category'] ?? null,
            'sun_requirement' => $attributes['sun_requirement'] ?? null,
            'water_requirement' => $attributes['water_requirement'] ?? null,
            'soil_preference' => $attributes['soil_preference'] ?? null,
            'companion_good' => $attributes['companion_good'] ?? null,
            'companion_bad' => $attributes['companion_bad'] ?? null,
            'rotation_family' => $attributes['rotation_family'] ?? null,
            'source' => 'manual',
        ]);

        return new ResolvedPlantResult($manualPlant, 'manual');
    }

    public function addPlantToGardenLibrary(int $gardenId, Plant $plant, array $attributes = []): GardenPlantLibrary
    {
        $entry = GardenPlantLibrary::query()->firstOrCreate(
            [
                'garden_id' => $gardenId,
                'plant_id' => $plant->id,
            ],
            [
                'custom_name' => $attributes['custom_name'] ?? null,
                'notes' => $attributes['notes'] ?? null,
                'is_favorite' => $attributes['is_favorite'] ?? false,
            ],
        );

        if (!$entry->wasRecentlyCreated) {
            $entry->fill([
                'custom_name' => $attributes['custom_name'] ?? $entry->custom_name,
                'notes' => $attributes['notes'] ?? $entry->notes,
                'is_favorite' => $attributes['is_favorite'] ?? $entry->is_favorite,
            ]);
            $entry->save();
        }

        return $entry->load('plant');
    }

    public function saveNormalizedPlant(array $attributes): Plant
    {
        $normalizedName = Plant::normalizeName($attributes['name'] ?? '');

        $plantQuery = Plant::query();

        if (!empty($attributes['external_id']) && !empty($attributes['source'])) {
            $plantQuery->where('external_id', (string) $attributes['external_id'])
                ->where('source', $attributes['source']);
        } else {
            $plantQuery->where('normalized_name', $normalizedName)
                ->orWhereRaw('LOWER(name) = ?', [$normalizedName]);
        }

        $plant = $plantQuery->first();
        $preparedAttributes = $this->preparePlantAttributes($attributes);

        if ($plant) {
            $plant->fill($this->mergePlantAttributes($plant, $preparedAttributes));
            $plant->save();

            return $plant->fresh();
        }

        return Plant::create($preparedAttributes);
    }

    private function preparePlantAttributes(array $attributes): array
    {
        return [
            'name' => trim((string) ($attributes['name'] ?? '')),
            'latin_name' => $attributes['latin_name'] ?? null,
            'category' => $attributes['category'] ?? null,
            'sun_requirement' => $attributes['sun_requirement'] ?? null,
            'water_requirement' => $attributes['water_requirement'] ?? null,
            'soil_preference' => $attributes['soil_preference'] ?? null,
            'companion_good' => $attributes['companion_good'] ?? null,
            'companion_bad' => $attributes['companion_bad'] ?? null,
            'rotation_family' => $attributes['rotation_family'] ?? null,
            'source' => $attributes['source'] ?? 'manual',
            'external_id' => $attributes['external_id'] ?? null,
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

            if (!$plant->{$key}) {
                $merged[$key] = $value;
            }
        }

        return $merged;
    }

    private function resolveProviderSearchQuery(string $query): SynonymLookupResult
    {
        $normalizedQuery = PlantSynonym::normalizeName($query);

        if ($normalizedQuery === '') {
            return new SynonymLookupResult(trim($query));
        }

        $synonym = $this->findSynonym($normalizedQuery);

        return new SynonymLookupResult(
            $synonym?->provider_search_name ?: $synonym?->search_name ?: trim($query),
            $synonym,
        );
    }

    private function findSynonym(string $normalizedQuery): ?PlantSynonym
    {
        return PlantSynonym::query()
            ->where('local_name', $normalizedQuery)
            ->first();
    }

    private function applySynonymDisplayName(array $attributes, ?PlantSynonym $synonym): array
    {
        if (!$synonym?->display_name) {
            return $attributes;
        }

        $attributes['name'] = $synonym->display_name;

        return $attributes;
    }

    private function getProviderName(): string
    {
        return match ($this->provider::class) {
            PerenualPlantProvider::class => 'perenual',
            MockPlantProvider::class => 'mock',
            default => config('plant-providers.default_provider', 'mock'),
        };
    }
}

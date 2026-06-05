<?php

namespace App\Services\Admin;

use App\Models\GardenPlantLibrary;
use App\Models\IgnoredDuplicateGroup;
use App\Models\Plant;
use App\Models\PlantAlias;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdminPlantReviewService
{
    public const FILTER_PENDING = 'pending';
    public const FILTER_MISSING_LATIN_NAME = 'missing_latin_name';
    public const FILTER_MISSING_IMAGE = 'missing_image';
    public const FILTER_POSSIBLE_DUPLICATES = 'possible_duplicates';
    public const FILTER_VERIFIED = 'verified';
    public const FILTER_USER_SUBMITTED = 'user_submitted';

    public function getAvailableFilters(): array
    {
        return [
            self::FILTER_PENDING,
            self::FILTER_MISSING_LATIN_NAME,
            self::FILTER_MISSING_IMAGE,
            self::FILTER_POSSIBLE_DUPLICATES,
            self::FILTER_VERIFIED,
            self::FILTER_USER_SUBMITTED,
        ];
    }

    public function getPossibleDuplicatePlantIds(): array
    {
        $network = $this->buildDuplicateNetwork();

        return collect($network['groups'])
            ->flatMap(fn (array $group) => $group['plant_ids'])
            ->map(fn (mixed $plantId) => (int) $plantId)
            ->unique()
            ->values()
            ->all();
    }

    public function getDuplicateGroups(): array
    {
        $network = $this->buildDuplicateNetwork();

        return array_values(array_map(function (array $group) use ($network) {
            $signals = [];

            foreach ($group['plant_ids'] as $plantId) {
                $signals = [...$signals, ...($network['signals_by_plant'][$plantId] ?? [])];
            }

            $signals = array_values(array_unique($signals));
            sort($signals);

            return [
                'group_key' => (string) $group['group_key'],
                'plant_ids' => $group['plant_ids'],
                'size' => count($group['plant_ids']),
                'signals' => array_slice($signals, 0, 5),
                'status' => 'active',
            ];
        }, $network['groups']));
    }

    public function getDuplicateGroup(string|int $groupKeyOrPlantId): ?array
    {
        $lookup = (string) $groupKeyOrPlantId;
        $lookupId = ctype_digit($lookup) ? (int) $lookup : null;
        $network = $this->buildDuplicateNetwork();

        foreach ($network['groups'] as $group) {
            if ((string) $group['group_key'] === $lookup) {
                return $group;
            }

            if ($lookupId !== null && in_array($lookupId, $group['plant_ids'], true)) {
                return $group;
            }
        }

        return null;
    }

    public function loadDuplicateGroupPlants(array $plantIds): Collection
    {
        $positions = array_flip($plantIds);

        return Plant::query()
            ->with(['aliases', 'translations', 'duplicateOfPlant'])
            ->whereIn('id', $plantIds)
            ->get()
            ->sortBy(fn (Plant $plant) => $positions[$plant->id] ?? PHP_INT_MAX)
            ->values();
    }

    public function getSignalsForPlantIds(array $plantIds): array
    {
        $network = $this->buildDuplicateNetwork();

        return collect($plantIds)
            ->mapWithKeys(fn (int $plantId) => [$plantId => $network['signals_by_plant'][$plantId] ?? []])
            ->all();
    }

    public function applyReviewQueueScope(Builder $query): Builder
    {
        $duplicateIds = $this->getPossibleDuplicatePlantIds();

        return $query->where(function (Builder $builder) use ($duplicateIds) {
            $builder
                ->whereIn('validation_status', ['pending', 'needs_review'])
                ->orWhereNull('latin_name')
                ->orWhereRaw("trim(coalesce(latin_name, '')) = ''")
                ->orWhereNull('image_url')
                ->orWhereRaw("trim(coalesce(image_url, '')) = ''")
                ->orWhere('is_duplicate', true);

            if ($duplicateIds !== []) {
                $builder->orWhereIn('id', $duplicateIds);
            }
        });
    }

    public function applyReviewQueueFilter(Builder $query, ?string $filter): Builder
    {
        $filter = is_string($filter) ? trim($filter) : null;

        if (!$filter) {
            return $this->applyReviewQueueScope($query);
        }

        if ($filter === self::FILTER_PENDING) {
            return $query->whereIn('validation_status', ['pending', 'needs_review']);
        }

        if ($filter === self::FILTER_MISSING_LATIN_NAME) {
            return $query->where(function (Builder $builder) {
                $builder
                    ->whereNull('latin_name')
                    ->orWhereRaw("trim(coalesce(latin_name, '')) = ''");
            });
        }

        if ($filter === self::FILTER_MISSING_IMAGE) {
            return $query->where(function (Builder $builder) {
                $builder
                    ->whereNull('image_url')
                    ->orWhereRaw("trim(coalesce(image_url, '')) = ''");
            });
        }

        if ($filter === self::FILTER_POSSIBLE_DUPLICATES) {
            $duplicateIds = $this->getPossibleDuplicatePlantIds();

            return $query->where(function (Builder $builder) use ($duplicateIds) {
                $builder->where('is_duplicate', true);

                if ($duplicateIds !== []) {
                    $builder->orWhereIn('id', $duplicateIds);
                }
            });
        }

        if ($filter === self::FILTER_VERIFIED) {
            return $query->where('validation_status', 'verified');
        }

        if ($filter === self::FILTER_USER_SUBMITTED) {
            return $query
                ->where('submitted_by_user', true)
                ->whereIn('validation_status', ['pending', 'needs_review']);
        }

        return $this->applyReviewQueueScope($query);
    }

    public function getDashboardStats(): array
    {
        $activeDuplicateGroups = $this->getDuplicateGroups();

        return [
            'pending_plants' => Plant::query()
                ->whereIn('validation_status', ['pending', 'needs_review'])
                ->count(),
            'plants_without_latin_name' => Plant::query()
                ->where(function (Builder $query) {
                    $query
                        ->whereNull('latin_name')
                        ->orWhereRaw("trim(coalesce(latin_name, '')) = ''");
                })
                ->count(),
            'plants_without_image' => Plant::query()
                ->where(function (Builder $query) {
                    $query
                        ->whereNull('image_url')
                        ->orWhereRaw("trim(coalesce(image_url, '')) = ''");
                })
                ->count(),
            'possible_duplicates' => count($activeDuplicateGroups),
            'user_submitted_plants' => Plant::query()
                ->where('submitted_by_user', true)
                ->whereIn('validation_status', ['pending', 'needs_review'])
                ->count(),
            'verified_plants' => Plant::query()
                ->where('validation_status', 'verified')
                ->count(),
        ];
    }

    public function mergePlants(array $selectedIds, int $primaryPlantId): Plant
    {
        $selectedIds = array_values(array_unique(array_map('intval', $selectedIds)));

        if (count($selectedIds) < 2 || !in_array($primaryPlantId, $selectedIds, true)) {
            throw ValidationException::withMessages([
                'selected_ids' => ['Izaberi najmanje dve biljke i označi glavnu biljku za merge.'],
            ]);
        }

        return DB::transaction(function () use ($selectedIds, $primaryPlantId) {
            $plants = Plant::query()
                ->with(['aliases', 'translations', 'synonyms', 'plantings', 'gardenLibraryEntries'])
                ->whereIn('id', $selectedIds)
                ->get()
                ->values();

            if ($plants->count() !== count($selectedIds)) {
                throw ValidationException::withMessages([
                    'selected_ids' => ['Neke izabrane biljke više ne postoje.'],
                ]);
            }

            /** @var Plant $primaryPlant */
            $primaryPlant = $plants->firstWhere('id', $primaryPlantId);
            $secondaryPlants = $plants->where('id', '!=', $primaryPlantId)->values();
            $conflicts = $this->detectMergeConflicts($plants);

            if ($conflicts !== []) {
                throw ValidationException::withMessages([
                    'merge' => ['Podaci nisu usklađeni. Uskladi latin_name, naziv, sliku, prevode ili aliase pre merge-a.'],
                    'conflicts' => $conflicts,
                ]);
            }

            $resolvedName = $this->resolveStringValue(
                $plants->pluck('name')->all(),
                fn (?string $value) => Plant::normalizeName($value),
            );
            $resolvedLatinName = $this->resolveStringValue(
                $plants->pluck('latin_name')->all(),
                fn (?string $value) => mb_strtolower(trim((string) $value)),
            );
            $resolvedImageUrl = $this->resolveStringValue(
                $plants->pluck('image_url')->all(),
                fn (?string $value) => trim((string) $value),
            );

            if ($this->isBlank($primaryPlant->name) && $resolvedName !== null) {
                $primaryPlant->name = $resolvedName;
            }

            if ($this->isBlank($primaryPlant->latin_name) && $resolvedLatinName !== null) {
                $primaryPlant->latin_name = $resolvedLatinName;
            }

            if ($this->isBlank($primaryPlant->image_url) && $resolvedImageUrl !== null) {
                $primaryPlant->image_url = $resolvedImageUrl;
            }

            $primaryPlant->is_duplicate = false;
            $primaryPlant->duplicate_of_plant_id = null;
            $primaryPlant->save();

            $this->mergeTranslationsIntoPrimary($primaryPlant, $plants);
            $this->mergeAliasesIntoPrimary($primaryPlant, $secondaryPlants, $selectedIds);

            foreach ($secondaryPlants as $secondaryPlant) {
                $secondaryPlant->plantings()->update(['plant_id' => $primaryPlant->id]);
                $secondaryPlant->synonyms()->update(['plant_id' => $primaryPlant->id]);
                $this->moveGardenLibraryEntries($secondaryPlant, $primaryPlant);

                Plant::query()
                    ->where('duplicate_of_plant_id', $secondaryPlant->id)
                    ->update(['duplicate_of_plant_id' => $primaryPlant->id]);

                $secondaryPlant->forceFill([
                    'is_duplicate' => true,
                    'duplicate_of_plant_id' => $primaryPlant->id,
                ])->save();

                $secondaryPlant->delete();
            }

            return $primaryPlant->fresh(['aliases', 'translations', 'duplicateOfPlant']);
        });
    }

    public function deletePlant(Plant $plant): void
    {
        if ($plant->plantings()->exists() || $plant->gardenLibraryEntries()->exists()) {
            throw ValidationException::withMessages([
                'delete' => ['Biljka je povezana sa postojećim zapisima i ne može biti obrisana.'],
            ]);
        }

        if (Plant::query()->where('duplicate_of_plant_id', $plant->id)->exists()) {
            throw ValidationException::withMessages([
                'delete' => ['Biljka je već izabrana kao glavna za druge duplikate i ne može biti obrisana.'],
            ]);
        }

        $plant->delete();
    }

    public function ignoreDuplicateGroup(string|int $groupKeyOrPlantId): ?array
    {
        $group = $this->getDuplicateGroup($groupKeyOrPlantId);

        if ($group === null) {
            return null;
        }

        $network = $this->buildDuplicateNetwork();
        $signals = [];

        foreach ($group['plant_ids'] as $plantId) {
            $signals = [...$signals, ...($network['signals_by_plant'][$plantId] ?? [])];
        }

        $signals = array_values(array_unique($signals));
        sort($signals);

        IgnoredDuplicateGroup::query()->updateOrCreate(
            ['group_signature' => $this->duplicateGroupSignature($group['plant_ids'])],
            [
                'group_key' => (string) $group['group_key'],
                'plant_ids' => $group['plant_ids'],
                'signals' => $signals,
            ],
        );

        return $group;
    }

    private function buildDuplicateNetwork(): array
    {
        $parent = [];
        $signalsByPlant = [];
        $plantsById = [];

        foreach ($this->collectDuplicateBuckets() as $bucket) {
            $plantIds = array_values(array_unique(array_map('intval', $bucket['plant_ids'])));

            if (count($plantIds) < 2) {
                continue;
            }

            foreach ($plantIds as $plantId) {
                $parent[$plantId] ??= $plantId;
                $signalsByPlant[$plantId] ??= [];
                $signalsByPlant[$plantId][] = $bucket['label'];
                $plantsById[$plantId] = ['id' => $plantId];
            }

            $firstId = $plantIds[0];
            for ($index = 1; $index < count($plantIds); $index++) {
                $this->unionPlantIds($parent, $firstId, $plantIds[$index]);
            }
        }

        $groups = [];
        foreach (array_keys($parent) as $plantId) {
            $root = $this->findPlantRoot($parent, $plantId);
            $groups[$root]['group_key'] = (string) $root;
            $groups[$root]['plant_ids'][] = $plantId;
        }

        $groups = array_values(array_map(function (array $group) {
            $group['plant_ids'] = array_values(array_unique($group['plant_ids']));
            sort($group['plant_ids']);
            $group['group_key'] = (string) $group['plant_ids'][0];
            $group['group_signature'] = $this->duplicateGroupSignature($group['plant_ids']);

            return $group;
        }, $groups));

        $ignoredSignatures = IgnoredDuplicateGroup::query()
            ->whereIn('group_signature', array_values(array_map(
                fn (array $group) => (string) $group['group_signature'],
                $groups,
            )))
            ->pluck('group_signature')
            ->all();

        if ($ignoredSignatures !== []) {
            $groups = array_values(array_filter(
                $groups,
                fn (array $group) => !in_array($group['group_signature'], $ignoredSignatures, true),
            ));
        }

        usort($groups, function (array $left, array $right) {
            $sizeComparison = count($right['plant_ids']) <=> count($left['plant_ids']);

            if ($sizeComparison !== 0) {
                return $sizeComparison;
            }

            return (int) $left['group_key'] <=> (int) $right['group_key'];
        });

        $activePlantIds = collect($groups)
            ->flatMap(fn (array $group) => $group['plant_ids'])
            ->map(fn (mixed $plantId) => (int) $plantId)
            ->unique()
            ->values()
            ->all();

        $plantsById = array_filter(
            $plantsById,
            fn (array $plant) => in_array((int) $plant['id'], $activePlantIds, true),
        );

        $signalsByPlant = array_filter(
            $signalsByPlant,
            fn (array $signals, int|string $plantId) => in_array((int) $plantId, $activePlantIds, true),
            ARRAY_FILTER_USE_BOTH,
        );

        foreach ($signalsByPlant as &$signals) {
            $signals = array_values(array_unique($signals));
            sort($signals);
        }
        unset($signals);

        return [
            'groups' => $groups,
            'signals_by_plant' => $signalsByPlant,
            'plants_by_id' => $plantsById,
        ];
    }

    private function collectDuplicateBuckets(): array
    {
        $buckets = [];

        $plants = Plant::query()
            ->get(['id', 'name', 'latin_name', 'normalized_name']);
        $activePlantIds = $plants->pluck('id')
            ->map(fn (mixed $id) => (int) $id)
            ->all();

        $latinGroups = [];
        $nameGroups = [];

        foreach ($plants as $plant) {
            $latinKey = $this->normalizeLatinName($plant->latin_name);
            if ($latinKey !== null) {
                $latinGroups[$latinKey]['label'] = 'Latin name match: ' . trim((string) $plant->latin_name);
                $latinGroups[$latinKey]['plant_ids'][] = $plant->id;
            }

            $nameKey = $this->normalizeDisplayName($plant->name);
            if ($nameKey !== null) {
                $nameGroups[$nameKey]['label'] = 'Display name match: ' . trim((string) $plant->name);
                $nameGroups[$nameKey]['plant_ids'][] = $plant->id;
            }
        }

        foreach ($latinGroups as $group) {
            if (count(array_unique($group['plant_ids'])) > 1) {
                $buckets[] = $group;
            }
        }

        foreach ($nameGroups as $group) {
            if (count(array_unique($group['plant_ids'])) > 1) {
                $buckets[] = $group;
            }
        }

        $aliasGroups = [];
        $aliases = PlantAlias::query()
            ->get(['plant_id', 'alias', 'normalized_alias']);

        foreach ($aliases as $alias) {
            if (!in_array((int) $alias->plant_id, $activePlantIds, true)) {
                continue;
            }

            $aliasKey = trim((string) $alias->normalized_alias);
            if ($aliasKey === '') {
                continue;
            }

            $aliasGroups[$aliasKey]['label'] = 'Alias match: ' . trim((string) $alias->alias);
            $aliasGroups[$aliasKey]['plant_ids'][] = (int) $alias->plant_id;
        }

        foreach ($aliasGroups as $group) {
            if (count(array_unique($group['plant_ids'])) > 1) {
                $buckets[] = $group;
            }
        }

        return $buckets;
    }

    private function detectMergeConflicts(Collection $plants): array
    {
        $conflicts = [];

        if ($this->hasStringConflict($plants->pluck('name')->all(), fn (?string $value) => Plant::normalizeName($value))) {
            $conflicts[] = 'display name';
        }

        if ($this->hasStringConflict($plants->pluck('latin_name')->all(), fn (?string $value) => $this->normalizeLatinName($value) ?? '')) {
            $conflicts[] = 'latin_name';
        }

        if ($this->hasStringConflict($plants->pluck('image_url')->all(), fn (?string $value) => trim((string) $value))) {
            $conflicts[] = 'image_url';
        }

        foreach (['sr', 'hr', 'en'] as $locale) {
            $values = $plants
                ->map(fn (Plant $plant) => optional($plant->translations->firstWhere('locale', $locale))->name)
                ->all();

            if ($this->hasStringConflict($values, fn (?string $value) => Plant::normalizeName($value))) {
                $conflicts[] = 'translation:' . $locale;
            }
        }

        $selectedIds = $plants->pluck('id')->map(fn ($id) => (int) $id)->all();
        $aliasKeys = $plants
            ->flatMap(fn (Plant $plant) => $plant->aliases->map(
                fn (PlantAlias $alias) => $alias->locale . '|' . trim((string) $alias->normalized_alias)
            ))
            ->filter(fn (string $key) => $key !== '' && !str_ends_with($key, '|'))
            ->unique()
            ->values();

        if ($aliasKeys->isNotEmpty()) {
            $externalAliases = PlantAlias::query()
                ->whereNotIn('plant_id', $selectedIds)
                ->where(function (Builder $query) use ($aliasKeys) {
                    foreach ($aliasKeys as $key) {
                        [$locale, $normalizedAlias] = explode('|', $key, 2);
                        $query->orWhere(function (Builder $nested) use ($locale, $normalizedAlias) {
                            $nested
                                ->where('locale', $locale)
                                ->where('normalized_alias', $normalizedAlias);
                        });
                    }
                })
                ->exists();

            if ($externalAliases) {
                $conflicts[] = 'aliases';
            }
        }

        return array_values(array_unique($conflicts));
    }

    private function mergeTranslationsIntoPrimary(Plant $primaryPlant, Collection $plants): void
    {
        foreach (['sr', 'hr', 'en'] as $locale) {
            $value = $this->resolveStringValue(
                $plants
                    ->map(fn (Plant $plant) => optional($plant->translations->firstWhere('locale', $locale))->name)
                    ->all(),
                fn (?string $translation) => Plant::normalizeName($translation),
            );

            if ($value === null) {
                continue;
            }

            $existingTranslation = $primaryPlant->translations->firstWhere('locale', $locale);
            if ($existingTranslation && !$this->isBlank($existingTranslation->name)) {
                continue;
            }

            $primaryPlant->translations()->updateOrCreate(
                ['locale' => $locale],
                [
                    'name' => $value,
                    'is_primary' => $locale === 'sr',
                ],
            );
        }
    }

    private function mergeAliasesIntoPrimary(Plant $primaryPlant, Collection $secondaryPlants, array $selectedIds): void
    {
        $existingAliasKeys = $primaryPlant->aliases
            ->mapWithKeys(fn (PlantAlias $alias) => [$alias->locale . '|' . $alias->normalized_alias => true])
            ->all();

        foreach ($secondaryPlants as $secondaryPlant) {
            foreach ($secondaryPlant->aliases as $alias) {
                $key = $alias->locale . '|' . $alias->normalized_alias;
                if (($existingAliasKeys[$key] ?? false) === true) {
                    continue;
                }

                $conflictsElsewhere = PlantAlias::query()
                    ->where('locale', $alias->locale)
                    ->where('normalized_alias', $alias->normalized_alias)
                    ->whereNotIn('plant_id', $selectedIds)
                    ->exists();

                if ($conflictsElsewhere) {
                    continue;
                }

                $primaryPlant->aliases()->create([
                    'locale' => $alias->locale,
                    'alias' => $alias->alias,
                    'normalized_alias' => $alias->normalized_alias,
                    'source' => $alias->source ?? 'merge',
                ]);

                $existingAliasKeys[$key] = true;
            }
        }
    }

    private function moveGardenLibraryEntries(Plant $secondaryPlant, Plant $primaryPlant): void
    {
        foreach ($secondaryPlant->gardenLibraryEntries as $entry) {
            $existing = GardenPlantLibrary::query()
                ->where('garden_id', $entry->garden_id)
                ->where('plant_id', $primaryPlant->id)
                ->first();

            if ($existing) {
                if ($this->isBlank($existing->custom_name) && !$this->isBlank($entry->custom_name)) {
                    $existing->custom_name = $entry->custom_name;
                }

                if ($this->isBlank($existing->notes) && !$this->isBlank($entry->notes)) {
                    $existing->notes = $entry->notes;
                } elseif (
                    !$this->isBlank($existing->notes)
                    && !$this->isBlank($entry->notes)
                    && trim((string) $existing->notes) !== trim((string) $entry->notes)
                ) {
                    $existing->notes = trim((string) $existing->notes) . "\n\n" . trim((string) $entry->notes);
                }

                $existing->is_favorite = $existing->is_favorite || $entry->is_favorite;
                $existing->save();
                $entry->delete();

                continue;
            }

            $entry->plant_id = $primaryPlant->id;
            $entry->save();
        }
    }

    private function resolveStringValue(array $values, callable $normalizer): ?string
    {
        $resolvedValues = [];

        foreach ($values as $value) {
            $trimmed = trim((string) $value);
            if ($trimmed === '') {
                continue;
            }

            $normalized = $normalizer($trimmed);
            if ($normalized === null || $normalized === '') {
                continue;
            }

            $resolvedValues[$normalized] = $resolvedValues[$normalized] ?? $trimmed;
        }

        if ($resolvedValues === []) {
            return null;
        }

        return array_values($resolvedValues)[0];
    }

    private function hasStringConflict(array $values, callable $normalizer): bool
    {
        $normalizedValues = [];

        foreach ($values as $value) {
            $trimmed = trim((string) $value);
            if ($trimmed === '') {
                continue;
            }

            $normalized = $normalizer($trimmed);
            if ($normalized === null || $normalized === '') {
                continue;
            }

            $normalizedValues[$normalized] = true;
        }

        return count($normalizedValues) > 1;
    }

    private function normalizeLatinName(?string $value): ?string
    {
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : mb_strtolower($trimmed);
    }

    private function normalizeDisplayName(?string $value): ?string
    {
        $normalized = Plant::normalizeName($value);

        return $normalized === '' ? null : $normalized;
    }

    private function isBlank(?string $value): bool
    {
        return trim((string) $value) === '';
    }

    private function findPlantRoot(array &$parent, int $plantId): int
    {
        if ($parent[$plantId] !== $plantId) {
            $parent[$plantId] = $this->findPlantRoot($parent, $parent[$plantId]);
        }

        return $parent[$plantId];
    }

    private function unionPlantIds(array &$parent, int $leftId, int $rightId): void
    {
        $leftRoot = $this->findPlantRoot($parent, $leftId);
        $rightRoot = $this->findPlantRoot($parent, $rightId);

        if ($leftRoot === $rightRoot) {
            return;
        }

        if ($leftRoot < $rightRoot) {
            $parent[$rightRoot] = $leftRoot;

            return;
        }

        $parent[$leftRoot] = $rightRoot;
    }

    private function duplicateGroupSignature(array $plantIds): string
    {
        $normalizedIds = array_values(array_unique(array_map('intval', $plantIds)));
        sort($normalizedIds);

        return sha1(implode(':', $normalizedIds));
    }
}

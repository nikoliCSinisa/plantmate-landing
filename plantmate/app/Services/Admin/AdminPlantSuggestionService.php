<?php

namespace App\Services\Admin;

use App\Models\Plant;
use App\Services\Plants\PerenualPlantProvider;
use App\Services\Plants\PlantNormalizer;
use App\Services\Plants\ProviderUnavailableException;
use App\Services\Plants\WikidataPlantResolver;
use App\Services\Plants\WikipediaSummaryService;
use App\Support\PlantNameNormalizer;

class AdminPlantSuggestionService
{
    public function __construct(
        private readonly PlantNormalizer $normalizer,
        private readonly WikidataPlantResolver $wikidataResolver,
        private readonly WikipediaSummaryService $wikipediaSummaryService,
    ) {
    }

    public function buildSuggestions(Plant $plant, string $source, array $draft = []): array
    {
        $source = in_array($source, ['auto', 'wikidata', 'perenual'], true) ? $source : 'auto';
        $queries = $this->buildQueries($plant, $draft);

        $wikidataSuggestion = in_array($source, ['auto', 'wikidata'], true)
            ? $this->fetchWikidataSuggestions($queries, $draft)
            : ['fields' => [], 'field_sources' => []];
        $perenualSuggestion = in_array($source, ['auto', 'perenual'], true)
            ? $this->fetchPerenualSuggestions($queries)
            : ['fields' => [], 'field_sources' => []];

        $fields = match ($source) {
            'wikidata' => $wikidataSuggestion['fields'],
            'perenual' => $perenualSuggestion['fields'],
            default => $this->mergeAutoFields(
                $wikidataSuggestion['fields'],
                $perenualSuggestion['fields'],
            ),
        };

        $fieldSources = match ($source) {
            'wikidata' => $wikidataSuggestion['field_sources'],
            'perenual' => $perenualSuggestion['field_sources'],
            default => $this->mergeAutoFieldSources(
                $wikidataSuggestion['field_sources'],
                $perenualSuggestion['field_sources'],
                array_keys($fields),
            ),
        };

        if ($fields === []) {
            return [
                'source' => $source,
                'message' => 'Nema dostupnih predloga iz izabranog izvora.',
                'fields' => [],
                'field_sources' => [],
            ];
        }

        return [
            'source' => $source,
            'message' => 'Predlozi su uspešno učitani. Pregledaj ih i primeni samo polja koja želiš.',
            'fields' => $fields,
            'field_sources' => $fieldSources,
        ];
    }

    /**
     * @return array<int, string>
     */
    private function buildQueries(Plant $plant, array $draft): array
    {
        $translationNames = collect($draft['translations'] ?? [])
            ->map(fn (mixed $translation) => is_array($translation) ? ($translation['name'] ?? null) : null)
            ->all();
        $aliasNames = collect($draft['aliases'] ?? [])
            ->map(fn (mixed $alias) => is_array($alias) ? ($alias['alias'] ?? null) : null)
            ->all();

        return collect([
            $draft['latin_name'] ?? null,
            $draft['name'] ?? null,
            $plant->latin_name,
            $plant->name,
            ...$translationNames,
            ...$aliasNames,
            ...$plant->translations()->pluck('name')->all(),
            ...$plant->aliases()->pluck('alias')->all(),
            ...$plant->synonyms()->pluck('display_name')->all(),
            ...$plant->synonyms()->pluck('local_name')->all(),
        ])->filter(fn (mixed $value) => is_string($value) && trim($value) !== '')
            ->map(fn (string $value) => trim(PlantNameNormalizer::repairDisplayText($value)))
            ->unique(fn (string $value) => mb_strtolower($value))
            ->values()
            ->all();
    }

    private function fetchWikidataSuggestions(array $queries, array $draft): array
    {
        $candidate = null;

        foreach ($queries as $query) {
            $candidates = $this->wikidataResolver->searchCandidates($query);
            $candidate = $candidates[0] ?? null;

            if ($candidate) {
                break;
            }
        }

        $summary = null;

        if ($candidate) {
            $summary = $this->wikipediaSummaryService->fetchForPlant(
                $candidate['wikipedia_url'] ?? $candidate['reference_url'] ?? null,
                $candidate['latin_name'] ?? null,
                $candidate['matched_display_name'] ?? $candidate['name'] ?? null,
            );
        }

        if (!$candidate) {
            foreach ($queries as $query) {
                $identity = $this->wikipediaSummaryService->resolvePlantIdentity($query);

                if (!$identity) {
                    continue;
                }

                $candidate = [
                    'matched_display_name' => $draft['name'] ?? null,
                    'name' => $identity['latin_name'] ?: $query,
                    'latin_name' => $identity['latin_name'] ?? null,
                    'description' => $identity['description'] ?? null,
                    'reference_url' => $identity['reference_url'] ?? null,
                    'image_url' => $identity['image_url'] ?? null,
                    'wikipedia_url' => $identity['reference_url'] ?? null,
                ];
                $summary = [
                    'description' => $identity['description'] ?? null,
                    'reference_url' => $identity['reference_url'] ?? null,
                    'image_url' => $identity['image_url'] ?? null,
                ];
                break;
            }
        }

        if (!$candidate && !$summary) {
            return ['fields' => [], 'field_sources' => []];
        }

        $fields = $this->filterEmptyFields([
            'name' => $this->nullableString($candidate['matched_display_name'] ?? $draft['name'] ?? null),
            'latin_name' => $this->nullableString($candidate['latin_name'] ?? null),
            'image_url' => $this->nullableString($summary['image_url'] ?? $candidate['image_url'] ?? null),
            'reference_url' => $this->nullableString(
                $summary['reference_url']
                    ?? $candidate['wikipedia_url']
                    ?? $candidate['reference_url']
                    ?? null,
            ),
            'description' => $this->nullableString($summary['description'] ?? $candidate['description'] ?? null),
        ]);

        return [
            'fields' => $fields,
            'field_sources' => array_fill_keys(array_keys($fields), 'wikidata_wikipedia'),
        ];
    }

    private function fetchPerenualSuggestions(array $queries): array
    {
        $provider = new PerenualPlantProvider(config('plant-providers.providers.perenual', []));
        $match = null;

        foreach ($queries as $query) {
            try {
                $match = $provider->searchPlantByName($query);
            } catch (ProviderUnavailableException) {
                return ['fields' => [], 'field_sources' => []];
            }

            if ($match) {
                break;
            }
        }

        if (!$match) {
            return ['fields' => [], 'field_sources' => []];
        }

        $details = null;

        try {
            if (!empty($match['id'])) {
                $details = $provider->getPlantDetails((string) $match['id']);
            }
        } catch (ProviderUnavailableException) {
            $details = null;
        }

        $normalized = $this->normalizer->normalize('perenual', $match, $details);
        $fields = $this->filterEmptyFields([
            'name' => $this->nullableString($normalized['name'] ?? null),
            'latin_name' => $this->nullableString($normalized['latin_name'] ?? null),
            'image_url' => $this->nullableString($normalized['image_url'] ?? null),
            'reference_url' => $this->nullableString($normalized['reference_url'] ?? null),
            'description' => $this->nullableString($normalized['description'] ?? null),
            'category' => $this->nullableString($normalized['category'] ?? null),
            'sun_needs' => $this->nullableString($normalized['sun_requirement'] ?? null),
            'sun_level' => $this->resolveSunLevel($normalized['sun_requirement'] ?? null),
            'water_needs' => $this->nullableString($normalized['water_requirement'] ?? null),
            'water_level' => $this->resolveWaterLevel($normalized['water_requirement'] ?? null),
            'soil_preference' => $this->nullableString($normalized['soil_preference'] ?? null),
            'soil_level' => $this->resolveSoilLevel($normalized['soil_preference'] ?? null),
            'sowing_months' => $this->decodeJsonList($normalized['sowing_months'] ?? null),
            'harvest_months' => $this->decodeJsonList($normalized['harvest_months'] ?? null),
            'harvest_timing' => $this->nullableString($normalized['harvest_timing'] ?? null),
            'common_pests' => $this->decodeJsonList($normalized['common_pests'] ?? null),
            'common_diseases' => $this->decodeJsonList($normalized['common_diseases'] ?? null),
            'companion_good' => $normalized['companion_good'] ?? null,
            'companion_bad' => $normalized['companion_bad'] ?? null,
            'fertilization_notes' => $this->nullableString($normalized['fertilization_notes'] ?? null),
            'care_notes' => $this->nullableString($normalized['care_notes'] ?? null),
        ]);

        return [
            'fields' => $fields,
            'field_sources' => array_fill_keys(array_keys($fields), 'perenual'),
        ];
    }

    private function mergeAutoFields(array $wikidataFields, array $perenualFields): array
    {
        $merged = [];

        foreach ([
            'name',
            'latin_name',
            'image_url',
            'reference_url',
            'description',
        ] as $field) {
            if (array_key_exists($field, $wikidataFields)) {
                $merged[$field] = $wikidataFields[$field];
            }
        }

        foreach ([
            'category',
            'sun_needs',
            'sun_level',
            'water_needs',
            'water_level',
            'soil_preference',
            'soil_level',
            'sowing_months',
            'harvest_months',
            'harvest_timing',
            'common_pests',
            'common_diseases',
            'companion_good',
            'companion_bad',
            'fertilization_notes',
            'care_notes',
        ] as $field) {
            if (array_key_exists($field, $perenualFields)) {
                $merged[$field] = $perenualFields[$field];
            }
        }

        foreach (['name', 'latin_name', 'image_url', 'reference_url', 'description'] as $field) {
            if (!array_key_exists($field, $merged) && array_key_exists($field, $perenualFields)) {
                $merged[$field] = $perenualFields[$field];
            }
        }

        foreach (['category'] as $field) {
            if (!array_key_exists($field, $merged) && array_key_exists($field, $wikidataFields)) {
                $merged[$field] = $wikidataFields[$field];
            }
        }

        return $this->filterEmptyFields($merged);
    }

    private function mergeAutoFieldSources(array $wikidataSources, array $perenualSources, array $fields): array
    {
        $sources = [];

        foreach ($fields as $field) {
            $sources[$field] = $wikidataSources[$field] ?? $perenualSources[$field] ?? 'auto';
        }

        return $sources;
    }

    private function filterEmptyFields(array $fields): array
    {
        return collect($fields)
            ->filter(function (mixed $value) {
                if ($value === null) {
                    return false;
                }

                if (is_string($value)) {
                    return trim($value) !== '';
                }

                if (is_array($value)) {
                    return $value !== [];
                }

                return true;
            })
            ->all();
    }

    private function decodeJsonList(mixed $value): ?array
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        $decoded = json_decode($value, true);

        if (!is_array($decoded)) {
            return null;
        }

        return array_values(array_filter(array_map(
            fn (mixed $item) => is_string($item) && trim($item) !== '' ? trim($item) : null,
            $decoded,
        )));
    }

    private function nullableString(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $trimmed = trim(PlantNameNormalizer::repairDisplayText($value));

        return $trimmed === '' ? null : $trimmed;
    }

    private function resolveSunLevel(mixed $value): ?int
    {
        return $this->resolveLevel($value, [
            ['level' => 5, 'keywords' => ['full sun', 'direct sun', 'puno sunca', 'puno sunce', 'jako sunce']],
            ['level' => 3, 'keywords' => ['filtered shade', 'part shade', 'partial shade', 'part sun', 'polusenka', 'blaga polusenka', 'filtrirana senka', 'sunce do polusenka']],
            ['level' => 1, 'keywords' => ['full shade', 'shade', 'senka', 'hlad']],
        ]);
    }

    private function resolveWaterLevel(mixed $value): ?int
    {
        return $this->resolveLevel($value, [
            ['level' => 5, 'keywords' => ['frequent', 'high', 'lots', 'cesto', 'često', 'redovno', 'regularno', 'obilno', 'mnogo', 'vlazno', 'vlažno']],
            ['level' => 3, 'keywords' => ['average', 'moderate', 'regular', 'umereno', 'umjereno', 'ravnomerno', 'ravnomjerno', 'stabilna vlaga', 'ujednaceno', 'ujednačeno']],
            ['level' => 1, 'keywords' => ['minimum', 'minimal', 'low', 'little', 'malo', 'retko', 'rijetko', 'suvo', 'suho', 'bez preplavljivanja']],
        ]);
    }

    private function resolveSoilLevel(mixed $value): ?int
    {
        $level = $this->resolveLevel($value, [
            ['level' => 5, 'keywords' => ['fertile', 'rich', 'humus', 'plodno', 'bogato', 'hranljivo', 'humusno']],
            ['level' => 4, 'keywords' => ['well-drained', 'well drained', 'loose', 'loamy', 'drenirano', 'propusno', 'rahlo', 'rastresito', 'duboko']],
            ['level' => 3, 'keywords' => ['light', 'medium', 'srednje', 'lagano', 'lako', 'peskovito', 'pjeskovito']],
            ['level' => 2, 'keywords' => ['sandy', 'dry', 'poor', 'suvo', 'suho', 'siromasno', 'siromašno']],
            ['level' => 1, 'keywords' => ['clay', 'heavy', 'compacted', 'glinovito', 'tesko', 'teško', 'zbijeno']],
        ]);

        return $level ?: ($this->nullableString(is_string($value) ? $value : null) ? 3 : null);
    }

    private function resolveLevel(mixed $value, array $levels): ?int
    {
        if (!is_string($value)) {
            return null;
        }

        $normalizedValue = $this->normalizeCareText($value);

        if ($normalizedValue === '') {
            return null;
        }

        $highestLevel = 0;
        $highestScore = 0;

        foreach ($levels as $entry) {
            $score = 0;

            foreach ($entry['keywords'] as $keyword) {
                if (str_contains($normalizedValue, $this->normalizeCareText($keyword))) {
                    $score++;
                }
            }

            if ($score > 0 && ($entry['level'] > $highestLevel || $score > $highestScore)) {
                $highestLevel = $entry['level'];
                $highestScore = $score;
            }
        }

        return $highestLevel ?: null;
    }

    private function normalizeCareText(string $value): string
    {
        $normalized = mb_strtolower(trim($value), 'UTF-8');
        $transliterated = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $normalized);

        return $transliterated !== false
            ? preg_replace('/\s+/', ' ', $transliterated) ?: ''
            : $normalized;
    }
}

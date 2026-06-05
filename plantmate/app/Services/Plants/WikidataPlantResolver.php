<?php

namespace App\Services\Plants;

use App\Models\PlantSynonym;
use App\Support\PlantNameNormalizer;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class WikidataPlantResolver
{
    public function searchCandidates(string $query): array
    {
        $trimmedQuery = trim($query);

        if ($trimmedQuery === '') {
            return [];
        }

        $entities = collect();

        foreach ($this->languages() as $language) {
            foreach ($this->queryVariants($trimmedQuery) as $variant) {
                $response = Http::baseUrl($this->apiBaseUrl())
                    ->timeout(10)
                    ->acceptJson()
                    ->get('', [
                        'action' => 'wbsearchentities',
                        'format' => 'json',
                        'language' => $language,
                        'type' => 'item',
                        'limit' => 5,
                        'search' => $variant,
                    ]);

                if (!$response->successful()) {
                    Log::warning('Wikidata search request failed.', [
                        'query' => $variant,
                        'language' => $language,
                        'status' => $response->status(),
                    ]);
                    continue;
                }

                $matches = $response->json('search');

                if (!is_array($matches) || $matches === []) {
                    continue;
                }

                $ids = collect($matches)
                    ->pluck('id')
                    ->filter(fn (mixed $id) => is_string($id) && $id !== '')
                    ->values()
                    ->all();

                if ($ids === []) {
                    continue;
                }

                $entityResponse = Http::baseUrl($this->apiBaseUrl())
                    ->timeout(10)
                    ->acceptJson()
                    ->get('', [
                        'action' => 'wbgetentities',
                        'format' => 'json',
                        'ids' => implode('|', $ids),
                        'languages' => implode('|', $this->languages()),
                        'languagefallback' => 1,
                        'props' => 'labels|descriptions|aliases|claims|sitelinks/urls',
                    ]);

                if (!$entityResponse->successful()) {
                    Log::warning('Wikidata entity request failed.', [
                        'query' => $variant,
                        'language' => $language,
                        'status' => $entityResponse->status(),
                    ]);
                    continue;
                }

                $entities = $entities->merge($this->mapEntities(
                    $trimmedQuery,
                    $language,
                    $entityResponse->json('entities') ?: [],
                ));
            }
        }

        $selected = $entities
            ->unique('external_id')
            ->sortByDesc('score')
            ->take(8)
            ->values()
            ->map(function (array $candidate) {
                unset($candidate['score']);

                return $candidate;
            })
            ->all();

        return $selected;
    }

    public function resolveCandidateByEntityId(string $entityId, ?string $query = null, ?string $preferredLanguage = null): ?array
    {
        $entityId = trim($entityId);

        if ($entityId === '') {
            return null;
        }

        $language = $preferredLanguage && in_array($preferredLanguage, $this->languages(), true)
            ? $preferredLanguage
            : 'sr';

        $response = Http::baseUrl($this->apiBaseUrl())
            ->timeout(10)
            ->acceptJson()
            ->get('', [
                'action' => 'wbgetentities',
                'format' => 'json',
                'ids' => $entityId,
                'languages' => implode('|', $this->languages()),
                'languagefallback' => 1,
                'props' => 'labels|descriptions|aliases|claims|sitelinks/urls',
            ]);

        if (!$response->successful()) {
            Log::warning('Wikidata entity lookup failed.', [
                'entity_id' => $entityId,
                'status' => $response->status(),
            ]);

            return null;
        }

        $entity = $response->json("entities.{$entityId}");

        if (!is_array($entity)) {
            return null;
        }

        $evaluation = $this->evaluateEntityCandidate($query ?: $entityId, $language, $entity);

        return $evaluation['accepted'] ? $evaluation['candidate'] : null;
    }

    private function mapEntities(string $query, string $language, array $entities): Collection
    {
        return collect($entities)
            ->filter(fn (mixed $entity) => is_array($entity))
            ->map(function (array $entity) use ($query, $language) {
                $evaluation = $this->evaluateEntityCandidate($query, $language, $entity);

                return $evaluation['accepted'] ? $evaluation['candidate'] : null;
            })
            ->filter();
    }

    private function evaluateEntityCandidate(string $query, string $language, array $entity): array
    {
        $latinName = $this->extractTaxonName($entity) ?: $this->extractLabel($entity, 'en');
        $label = $this->extractLabel($entity, $language)
            ?: $this->extractLabel($entity, 'sr')
            ?: $this->extractLabel($entity, 'sh')
            ?: $this->extractLabel($entity, 'en');
        $description = $this->extractDescription($entity, $language) ?: $this->extractDescription($entity, 'en');
        $externalId = $entity['id'] ?? null;

        if (!$latinName && !$label) {
            return [
                'accepted' => false,
                'candidate' => null,
                'rejected_candidate' => [
                    'label' => $label,
                    'qid' => $externalId,
                    'reason' => 'missing_identity',
                    'description' => $description,
                ],
            ];
        }

        $botanicalSignals = $this->extractBotanicalSignals($entity, $label, $latinName);
        $rejectionReasons = $this->rejectionReasons($entity, $botanicalSignals);

        if ($rejectionReasons !== []) {
            return [
                'accepted' => false,
                'candidate' => null,
                'rejected_candidate' => [
                    'label' => $label,
                    'qid' => $externalId,
                    'reason' => $this->normalizeRejectionReason($rejectionReasons[0]),
                    'description' => $description,
                ],
            ];
        }

        $aliases = $this->extractAliases($entity);
        $score = $this->scoreCandidate(
            $query,
            $latinName,
            $label,
            $aliases,
            $entity,
            $botanicalSignals,
        );

        if ($score <= 0) {
            return [
                'accepted' => false,
                'candidate' => null,
                'rejected_candidate' => [
                    'label' => $label,
                    'qid' => $externalId,
                    'reason' => 'low_confidence',
                    'description' => $description,
                ],
            ];
        }

        $candidate = [
            'id' => 0,
            'plant_id' => null,
            'name' => $latinName ?: $label,
            'latin_name' => $latinName ?: $label,
            'description' => $this->extractDescription($entity, $language),
            'known_local_aliases' => $aliases,
            'matched_display_name' => $this->resolveMatchedDisplayName($query, $latinName ?: $label, $aliases),
            'source' => 'wikidata',
            'result_source' => 'wikidata',
            'external_id' => $externalId,
            'source_url' => isset($entity['id']) ? "https://www.wikidata.org/wiki/{$entity['id']}" : null,
            'wikipedia_url' => $this->extractWikipediaUrl($entity),
            'image_url' => $this->extractImageUrl($entity),
            'is_plant_entity' => true,
            'score' => $score,
        ];

        return [
            'accepted' => true,
            'candidate' => $candidate,
            'rejected_candidate' => null,
        ];
    }

    private function normalizeRejectionReason(string $reason): string
    {
        $normalized = Str::of($reason)
            ->lower()
            ->replace(': ', '_')
            ->replace(' ', '_')
            ->replace('-', '_')
            ->value();

        return match (true) {
            str_contains($normalized, 'non_plant') => 'non_plant',
            str_contains($normalized, 'missing_taxon_signal') => 'missing_taxon_signal',
            str_contains($normalized, 'wrong_description') => 'wrong_description',
            default => $normalized,
        };
    }

    private function rejectionReasons(array $entity, array $botanicalSignals): array
    {
        $reasons = [];
        $descriptions = collect($this->languages())
            ->map(fn (string $language) => $this->extractDescription($entity, $language))
            ->filter(fn (mixed $value) => is_string($value) && trim($value) !== '')
            ->map(fn (string $value) => mb_strtolower(trim($value)));

        foreach ($descriptions as $description) {
            foreach ($this->blockedDescriptionKeywords() as $blockedKeyword) {
                if (str_contains($description, $blockedKeyword)) {
                    $reasons[] = 'wrong description: ' . $blockedKeyword;
                }
            }
        }

        if ($botanicalSignals['has_non_plant_claim']) {
            $reasons[] = 'non-plant';
        }

        if (!$this->isPlantEntity($botanicalSignals)) {
            $reasons[] = 'missing taxon signal';
        }

        return array_values(array_unique($reasons));
    }

    private function scoreCandidate(
        string $query,
        ?string $latinName,
        ?string $label,
        array $aliases,
        array $entity,
        array $botanicalSignals,
    ): int {
        $normalizedQuery = $this->normalize($query);
        $normalizedLatin = $this->normalize($latinName);
        $normalizedLabel = $this->normalize($label);
        $normalizedAliases = array_map(fn (string $alias) => $this->normalize($alias), $aliases);
        $description = strtolower($this->extractDescription($entity, 'en') ?: $this->extractDescription($entity, 'sr') ?: '');

        $score = 0;

        if ($normalizedQuery !== '' && in_array($normalizedQuery, [$normalizedLatin, $normalizedLabel], true)) {
            $score += 1000;
        }

        if ($normalizedQuery !== '' && in_array($normalizedQuery, $normalizedAliases, true)) {
            $score += 850;
        }

        if (
            $normalizedQuery !== ''
            && (
                str_contains($normalizedLatin, $normalizedQuery)
                || str_contains($normalizedLabel, $normalizedQuery)
                || collect($normalizedAliases)->contains(fn (string $alias) => str_contains($alias, $normalizedQuery))
            )
        ) {
            $score += 350;
        }

        if ($this->extractTaxonName($entity)) {
            $score += 380;
        }

        if ($botanicalSignals['has_parent_taxon']) {
            $score += 220;
        }

        if ($botanicalSignals['has_taxon_rank']) {
            $score += 180;
        }

        if ($botanicalSignals['has_image']) {
            $score += 40;
        }

        if ($botanicalSignals['has_wikipedia']) {
            $score += 60;
        }

        if ($botanicalSignals['has_plant_description']) {
            $score += 120;
        }

        if ($this->looksLikeLatinName($latinName)) {
            $score += 160;
        }

        if ($this->looksLikeCultivar($description)) {
            $score -= 120;
        }

        if ($this->looksLikeSubspecies($description)) {
            $score -= 60;
        }

        return $score;
    }

    private function shouldRejectEntity(array $entity, array $botanicalSignals): bool
    {
        $descriptions = collect($this->languages())
            ->map(fn (string $language) => $this->extractDescription($entity, $language))
            ->filter(fn (mixed $value) => is_string($value) && trim($value) !== '')
            ->map(fn (string $value) => mb_strtolower(trim($value)));

        foreach ($descriptions as $description) {
            foreach ($this->blockedDescriptionKeywords() as $blockedKeyword) {
                if (str_contains($description, $blockedKeyword)) {
                    return true;
                }
            }
        }

        if ($botanicalSignals['has_non_plant_claim']) {
            return true;
        }

        return false;
    }

    private function isPlantEntity(array $botanicalSignals): bool
    {
        if ($botanicalSignals['has_taxon_name']) {
            return true;
        }

        if ($botanicalSignals['has_parent_taxon'] || $botanicalSignals['has_taxon_rank']) {
            return true;
        }

        if ($botanicalSignals['has_plant_claim']) {
            return true;
        }

        return $botanicalSignals['has_plant_description'];
    }

    private function blockedDescriptionKeywords(): array
    {
        return [
            'extract',
            'essential oil',
            'chemical compound',
            'chemical',
            'medication',
            'drug',
            'protein',
            'enzyme',
            'scientific article',
            'research article',
            'journal article',
            'academic journal',
            'paper',
            'publication',
            'book',
            'island',
            'river',
            'settlement',
            'village',
            'town',
            'city',
            'municipality',
            'district',
            'neighbourhood',
            'neighborhood',
            'person',
            'human',
            'organization',
            'company',
            'association',
            'film',
            'movie',
            'song',
            'album',
            'novel',
        ];
    }

    private function looksLikeCultivar(string $description): bool
    {
        return str_contains($description, 'cultivar');
    }

    private function looksLikeSubspecies(string $description): bool
    {
        return str_contains($description, 'subspecies') || str_contains($description, 'variety of plant');
    }

    private function resolveMatchedDisplayName(string $query, ?string $latinName, array $aliases): ?string
    {
        $normalizedQuery = $this->normalize($query);

        if ($normalizedQuery === '' || $normalizedQuery === $this->normalize($latinName)) {
            return null;
        }

        foreach ($aliases as $alias) {
            if ($this->normalize($alias) === $normalizedQuery) {
                return PlantSynonym::normalizeDisplayName($alias) ?: $alias;
            }
        }

        return PlantSynonym::normalizeDisplayName($query) ?: trim($query);
    }

    private function extractTaxonName(array $entity): ?string
    {
        $claim = $entity['claims']['P225'][0]['mainsnak']['datavalue']['value'] ?? null;

        return is_string($claim) && trim($claim) !== '' ? trim($claim) : null;
    }

    private function extractLabel(array $entity, string $language): ?string
    {
        $value = $entity['labels'][$language]['value'] ?? null;

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private function extractDescription(array $entity, string $language): ?string
    {
        $value = $entity['descriptions'][$language]['value'] ?? null;

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private function extractAliases(array $entity): array
    {
        $aliases = [];

        foreach ($this->languages() as $language) {
            foreach (($entity['aliases'][$language] ?? []) as $alias) {
                $value = $alias['value'] ?? null;

                if (is_string($value) && trim($value) !== '') {
                    $aliases[] = trim($value);
                }
            }
        }

        return array_values(array_unique($aliases));
    }

    private function extractWikipediaUrl(array $entity): ?string
    {
        foreach (['srwiki', 'shwiki', 'enwiki'] as $site) {
            $url = $entity['sitelinks'][$site]['url'] ?? null;

            if (is_string($url) && trim($url) !== '') {
                return $this->preferSerbianLatinWikipediaUrl(trim($url));
            }
        }

        return null;
    }

    private function extractImageUrl(array $entity): ?string
    {
        $fileName = $entity['claims']['P18'][0]['mainsnak']['datavalue']['value'] ?? null;

        if (!is_string($fileName) || trim($fileName) === '') {
            return null;
        }

        return 'https://commons.wikimedia.org/wiki/Special:FilePath/' . rawurlencode(trim($fileName));
    }

    private function extractBotanicalSignals(array $entity, ?string $label, ?string $latinName): array
    {
        $instanceIds = $this->extractClaimEntityIds($entity, 'P31');
        $subclassIds = $this->extractClaimEntityIds($entity, 'P279');
        $descriptions = collect($this->languages())
            ->map(fn (string $language) => $this->extractDescription($entity, $language))
            ->filter(fn (mixed $value) => is_string($value) && trim($value) !== '')
            ->map(fn (string $value) => mb_strtolower(trim($value)))
            ->values()
            ->all();
        $combinedText = implode(' ', array_filter([
            mb_strtolower((string) $label),
            mb_strtolower((string) $latinName),
            ...$descriptions,
        ]));

        return [
            'has_taxon_name' => $this->extractTaxonName($entity) !== null,
            'has_parent_taxon' => $this->extractClaimEntityIds($entity, 'P171') !== [],
            'has_taxon_rank' => $this->extractClaimEntityIds($entity, 'P105') !== [],
            'has_image' => $this->extractImageUrl($entity) !== null,
            'has_wikipedia' => $this->extractWikipediaUrl($entity) !== null,
            'has_plant_description' => $this->containsKeyword($combinedText, $this->plantDescriptionKeywords()),
            'has_plant_claim' => $this->containsAnyClaimId($instanceIds, $subclassIds, $this->allowedPlantEntityIds()),
            'has_non_plant_claim' => $this->containsAnyClaimId($instanceIds, $subclassIds, $this->blockedEntityIds()),
        ];
    }

    private function extractClaimEntityIds(array $entity, string $propertyId): array
    {
        $claims = $entity['claims'][$propertyId] ?? [];

        if (!is_array($claims)) {
            return [];
        }

        return collect($claims)
            ->map(function (mixed $claim) {
                $id = $claim['mainsnak']['datavalue']['value']['id'] ?? null;

                return is_string($id) && $id !== '' ? $id : null;
            })
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    private function containsKeyword(string $text, array $keywords): bool
    {
        foreach ($keywords as $keyword) {
            if (str_contains($text, $keyword)) {
                return true;
            }
        }

        return false;
    }

    private function containsAnyClaimId(array $instanceIds, array $subclassIds, array $expectedIds): bool
    {
        $ids = collect([$instanceIds, $subclassIds])->flatten()->filter()->unique()->all();

        foreach ($ids as $id) {
            if (in_array($id, $expectedIds, true)) {
                return true;
            }
        }

        return false;
    }

    private function plantDescriptionKeywords(): array
    {
        return [
            'taxon',
            'plant',
            'species of plant',
            'species of flowering plant',
            'flowering plant',
            'crop',
            'vegetable',
            'fruit',
            'herb',
            'botanical',
            'cabbage',
            'tomato',
            'pea',
            'capsicum',
        ];
    }

    private function allowedPlantEntityIds(): array
    {
        return [
            'Q16521',
            'Q756',
            'Q11004',
            'Q1364',
        ];
    }

    private function blockedEntityIds(): array
    {
        return [
            'Q5',
            'Q515',
            'Q23442',
            'Q82794',
            'Q43229',
            'Q11424',
            'Q7725634',
            'Q482994',
        ];
    }

    private function looksLikeLatinName(?string $value): bool
    {
        if (!is_string($value) || trim($value) === '') {
            return false;
        }

        return (bool) preg_match('/^[A-Z][a-z-]+(?:\s+[a-z][a-z-]+){1,3}$/', trim($value));
    }

    private function queryVariants(string $query): array
    {
        $trimmed = Str::of($query)->squish()->trim()->value();
        $latin = PlantNameNormalizer::transliterateSerbianToLatin($trimmed);
        $cyrillic = PlantNameNormalizer::transliterateSerbianToCyrillic($trimmed);
        $ascii = Str::of($latin)->ascii()->value();

        return array_values(array_unique(array_filter([
            $trimmed,
            Str::lower($trimmed),
            $latin,
            Str::lower($latin),
            $cyrillic,
            $ascii,
        ])));
    }

    private function normalize(?string $value): string
    {
        return PlantNameNormalizer::normalizeSerbianLookup($value);
    }

    private function preferSerbianLatinWikipediaUrl(string $url): string
    {
        $parts = parse_url($url);
        $host = $parts['host'] ?? '';
        $path = $parts['path'] ?? '';

        if (!is_string($host) || !str_ends_with($host, 'sr.wikipedia.org') || !is_string($path)) {
            return $url;
        }

        if (str_starts_with($path, '/sr-el/')) {
            return $url;
        }

        if (str_starts_with($path, '/sr-el/')) {
            return $url;
        }

        if (str_starts_with($path, '/wiki/')) {
            $slug = urldecode(Str::after($path, '/wiki/'));
        } elseif (str_starts_with($path, '/sr/')) {
            $slug = urldecode(Str::after($path, '/sr/'));
        } else {
            return $url;
        }

        $latinSlug = str_replace(' ', '_', PlantNameNormalizer::transliterateSerbianToLatin($slug));
        $query = isset($parts['query']) ? '?' . $parts['query'] : '';
        $fragment = isset($parts['fragment']) ? '#' . $parts['fragment'] : '';

        return sprintf('https://%s/sr-el/%s%s%s', $host, rawurlencode($latinSlug), $query, $fragment);
    }

    private function languages(): array
    {
        return ['sr', 'sh', 'en'];
    }

    private function apiBaseUrl(): string
    {
        return rtrim((string) config('services.wikidata.base_url', 'https://www.wikidata.org/w/api.php'), '/');
    }
}

<?php

namespace App\Services\Plants;

use App\Support\PlantNameNormalizer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class WikipediaSummaryService
{
    public function fetchForPlant(
        ?string $wikipediaUrl = null,
        ?string $latinName = null,
        ?string $fallbackName = null,
    ): ?array {
        $slug = $this->resolveSlug($wikipediaUrl, $latinName, $fallbackName);

        if (!$slug) {
            return null;
        }

        $cacheMinutes = max(1, (int) config('services.wikipedia.summary_cache_minutes', 10080));

        return Cache::remember(
            'wikipedia-summary:' . sha1($slug),
            now()->addMinutes($cacheMinutes),
            fn () => $this->requestSummary($slug),
        );
    }

    public function resolvePlantIdentity(string $query, array $locales = ['sr', 'en', 'hr']): ?array
    {
        $normalizedQuery = $this->normalizeTitle($query);

        if (!$normalizedQuery) {
            return null;
        }

        foreach ($locales as $locale) {
            foreach ($this->titleVariants($normalizedQuery, $locale) as $exactTitle) {
                $exactMatch = $this->resolveFromTitle($exactTitle, $locale);

                if ($exactMatch) {
                    return $exactMatch;
                }
            }

            foreach ($this->titleVariants($normalizedQuery, $locale) as $variant) {
                foreach ($this->searchTitles($variant, $locale) as $title) {
                    $candidate = $this->resolveFromTitle($title, $locale);

                    if ($candidate) {
                        return $candidate;
                    }
                }
            }
        }

        return null;
    }

    private function requestSummary(string $slug): ?array
    {
        $summaries = [
            $this->requestLocalizedSummary($slug, 'sr'),
            $this->requestLocalizedSummary($slug, 'en'),
            $this->requestLocalizedSummary($slug, 'hr'),
        ];
        $availableSummaries = array_values(array_filter($summaries));

        if ($availableSummaries === []) {
            return null;
        }

        return [
            'description' => $this->firstSummaryValue($availableSummaries, 'description'),
            'image_url' => $this->firstSummaryValue($availableSummaries, 'image_url'),
            'thumbnail_url' => $this->firstSummaryValue($availableSummaries, 'thumbnail_url'),
            'reference_url' => $this->firstSummaryValue($availableSummaries, 'reference_url'),
            'wikidata_id' => $this->firstSummaryValue($availableSummaries, 'wikidata_id'),
        ];
    }

    private function requestLocalizedSummary(string $slug, string $locale): ?array
    {
        try {
            $response = Http::withHeaders([
                'User-Agent' => $this->userAgent(),
            ])->baseUrl($this->summaryBaseUrl($locale))
                ->timeout(10)
                ->acceptJson()
                ->get('/' . rawurlencode($slug));
        } catch (\Throwable $exception) {
            Log::warning('Wikipedia summary request failed.', [
                'slug' => $slug,
                'locale' => $locale,
                'message' => $exception->getMessage(),
            ]);

            return null;
        }

        if (!$response->successful()) {
            Log::warning('Wikipedia summary returned a non-success response.', [
                'slug' => $slug,
                'locale' => $locale,
                'status' => $response->status(),
            ]);

            return null;
        }

        $payload = $response->json();

        if (!is_array($payload)) {
            Log::warning('Wikipedia summary returned a malformed payload.', [
                'slug' => $slug,
                'locale' => $locale,
            ]);

            return null;
        }

        return [
            'description' => $this->normalizeSummaryDescription(
                $this->nullableTrim($payload['extract'] ?? null),
                $locale,
            ),
            'image_url' => $this->nullableTrim(
                $payload['originalimage']['source']
                    ?? $payload['thumbnail']['source']
                    ?? null,
            ),
            'thumbnail_url' => $this->nullableTrim($payload['thumbnail']['source'] ?? null),
            'reference_url' => $this->preferSerbianLatinWikipediaUrl(
                $this->nullableTrim($payload['content_urls']['desktop']['page'] ?? null),
            ),
            'wikidata_id' => $this->nullableTrim($payload['wikibase_item'] ?? null),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function searchTitles(string $query, string $locale): array
    {
        try {
            $response = Http::withHeaders([
                'User-Agent' => $this->userAgent(),
            ])->baseUrl($this->searchBaseUrl($locale))
                ->timeout(10)
                ->acceptJson()
                ->get('', [
                    'action' => 'query',
                    'format' => 'json',
                    'list' => 'search',
                    'srsearch' => $query,
                    'srlimit' => 5,
                ]);
        } catch (\Throwable $exception) {
            Log::warning('Wikipedia search request failed.', [
                'query' => $query,
                'locale' => $locale,
                'message' => $exception->getMessage(),
            ]);

            return [];
        }

        if (!$response->successful()) {
            Log::warning('Wikipedia search returned a non-success response.', [
                'query' => $query,
                'locale' => $locale,
                'status' => $response->status(),
            ]);

            return [];
        }

        $results = $response->json('query.search');

        if (!is_array($results)) {
            return [];
        }

        return collect($results)
            ->pluck('title')
            ->filter(fn (mixed $title) => is_string($title) && trim($title) !== '')
            ->map(fn (string $title) => trim($title))
            ->unique()
            ->values()
            ->all();
    }

    private function resolveFromTitle(string $title, string $locale): ?array
    {
        $summary = $this->requestLocalizedSummary($title, $locale);
        $pageSource = $this->requestPageSource($title, $locale);
        $latinName = $this->extractScientificName(
            $summary['description'] ?? null,
            $pageSource,
        );

        if (!$summary && !$latinName) {
            return null;
        }

        if (empty($summary['wikidata_id']) && !$latinName) {
            return null;
        }

        return [
            'title' => $title,
            'locale' => $locale,
            'lookup_key' => $this->sharedLookupKey($title),
            'description' => $summary['description'] ?? null,
            'reference_url' => $summary['reference_url'] ?? $this->buildWikipediaUrl($title, $locale),
            'wikidata_id' => $summary['wikidata_id'] ?? null,
            'latin_name' => $latinName,
            'image_url' => $summary['image_url'] ?? null,
        ];
    }

    private function requestPageSource(string $title, string $locale): ?string
    {
        try {
            $response = Http::withHeaders([
                'User-Agent' => $this->userAgent(),
            ])->baseUrl($this->searchBaseUrl($locale))
                ->timeout(10)
                ->acceptJson()
                ->get('', [
                    'action' => 'query',
                    'format' => 'json',
                    'prop' => 'revisions',
                    'titles' => $title,
                    'redirects' => 1,
                    'rvslots' => 'main',
                    'rvprop' => 'content',
                    'formatversion' => 2,
                ]);
        } catch (\Throwable $exception) {
            Log::warning('Wikipedia page source request failed.', [
                'title' => $title,
                'locale' => $locale,
                'message' => $exception->getMessage(),
            ]);

            return null;
        }

        if (!$response->successful()) {
            Log::warning('Wikipedia page source returned a non-success response.', [
                'title' => $title,
                'locale' => $locale,
                'status' => $response->status(),
            ]);

            return null;
        }

        $pages = $response->json('query.pages');

        if (!is_array($pages)) {
            return null;
        }

        $page = $pages[0] ?? null;

        if (!is_array($page)) {
            return null;
        }

        return $this->nullableTrim($page['revisions'][0]['slots']['main']['content'] ?? null);
    }

    private function extractScientificName(?string ...$sources): ?string
    {
        foreach ($sources as $source) {
            $candidate = $this->extractScientificNameFromText($source);

            if ($candidate) {
                return $candidate;
            }
        }

        return null;
    }

    private function extractScientificNameFromText(?string $source): ?string
    {
        if (!is_string($source) || trim($source) === '') {
            return null;
        }

        $normalized = html_entity_decode($source, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $normalized = preg_replace('/<ref\b[^>]*>.*?<\/ref>/isu', ' ', $normalized) ?: $normalized;
        $normalized = preg_replace('/{{.*?}}/su', ' ', $normalized) ?: $normalized;
        $normalized = preg_replace('/\[\[(?:[^\]|]+\|)?([^\]]+)\]\]/u', '$1', $normalized) ?: $normalized;
        $normalized = preg_replace('/<[^>]+>/', ' ', $normalized) ?: $normalized;
        $normalized = preg_replace('/\s+/u', ' ', $normalized) ?: $normalized;

        $patterns = [
            '/\|\s*(?:latinski[_ ]naziv|znanstveni[_ ]naziv|scientific[_ ]name|binomial[_ ]name)\s*=\s*([A-Z][A-Za-z.-]+(?:\s+(?:var\.\s+|subsp\.\s+|ssp\.\s+|f\.\s+)?[a-z-]+){1,4})/u',
            '/\b(?:lat\.?|latinski naziv(?: je)?|scientific name(?: is)?|binomial name(?: is)?)\s*:?\s*([A-Z][A-Za-z.-]+(?:\s+(?:var\.\s+|subsp\.\s+|ssp\.\s+|f\.\s+)?[a-z-]+){1,4})/u',
            '/\'{2,5}\s*([A-Z][A-Za-z.-]+(?:\s+(?:var\.|subsp\.|ssp\.|f\.)\s+[a-z-]+|\s+[a-z-]+){1,4})\s*\'{2,5}/u',
            '/\b([A-Z][a-z-]+(?:\s+(?:var\.|subsp\.|ssp\.|f\.)\s+[a-z-]+|\s+[a-z-]+){1,4})\b/u',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $normalized, $matches) !== 1) {
                continue;
            }

            $candidate = trim($matches[1] ?? '');
            $candidate = preg_replace('/\s+/u', ' ', $candidate) ?: $candidate;

            if ($this->looksLikeScientificName($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private function looksLikeScientificName(?string $value): bool
    {
        if (!is_string($value) || trim($value) === '') {
            return false;
        }

        return preg_match(
            '/^[A-Z][a-z-]+(?:\s+(?:var\.|subsp\.|ssp\.|f\.)\s+[a-z-]+|\s+[a-z-]+){1,4}$/u',
            trim($value),
        ) === 1;
    }

    private function resolveSlug(
        ?string $wikipediaUrl,
        ?string $latinName,
        ?string $fallbackName,
    ): ?string {
        $fromUrl = $this->slugFromWikipediaUrl($wikipediaUrl);

        if ($fromUrl) {
            return $fromUrl;
        }

        foreach ([$latinName, $fallbackName] as $candidate) {
            $normalized = $this->normalizeTitle($candidate);

            if ($normalized) {
                return $normalized;
            }
        }

        return null;
    }

    private function slugFromWikipediaUrl(?string $url): ?string
    {
        if (!$url) {
            return null;
        }

        $path = parse_url($url, PHP_URL_PATH);

        if (!is_string($path)) {
            return null;
        }

        if (str_contains($path, '/wiki/')) {
            return $this->normalizeTitle(urldecode(Str::after($path, '/wiki/')));
        }

        if (str_contains($path, '/sr-el/')) {
            return $this->normalizeTitle(urldecode(Str::after($path, '/sr-el/')));
        }

        if (str_contains($path, '/sr/')) {
            return $this->normalizeTitle(urldecode(Str::after($path, '/sr/')));
        }

        return null;
    }

    private function normalizeTitle(?string $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $trimmed = trim(str_replace('_', ' ', $value));

        if ($trimmed === '') {
            return null;
        }

        return preg_replace('/\s+/u', ' ', $trimmed) ?: null;
    }

    /**
     * @return array<int, string>
     */
    private function titleVariants(string $title, string $locale): array
    {
        if ($locale !== 'sr') {
            return [$title];
        }

        return collect([
            $title,
            $this->normalizeTitle(PlantNameNormalizer::transliterateSerbianToLatin($title)),
            $this->normalizeTitle(PlantNameNormalizer::transliterateSerbianToCyrillic($title)),
        ])->filter(fn (mixed $value) => is_string($value) && trim($value) !== '')
            ->unique(fn (string $value) => $this->sharedLookupKey($value))
            ->values()
            ->all();
    }

    private function sharedLookupKey(?string $value): string
    {
        return PlantNameNormalizer::normalizeSerbianLookup($value);
    }

    private function nullableTrim(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }

    private function buildWikipediaUrl(string $title, string $locale): string
    {
        if ($locale === 'sr') {
            $latinSlug = str_replace(' ', '_', PlantNameNormalizer::transliterateSerbianToLatin($title));

            return sprintf('https://sr.wikipedia.org/sr-el/%s', rawurlencode($latinSlug));
        }

        return sprintf('https://%s.wikipedia.org/wiki/%s', $locale, rawurlencode(str_replace(' ', '_', $title)));
    }

    private function preferSerbianLatinWikipediaUrl(?string $url): ?string
    {
        if (!is_string($url) || trim($url) === '') {
            return null;
        }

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

    private function summaryBaseUrl(string $locale = 'en'): string
    {
        $configKey = match ($locale) {
            'sr' => 'services.wikipedia.sr_summary_base_url',
            'hr' => 'services.wikipedia.hr_summary_base_url',
            default => 'services.wikipedia.summary_base_url',
        };
        $defaultUrl = match ($locale) {
            'sr' => 'https://sr.wikipedia.org/api/rest_v1/page/summary',
            'hr' => 'https://hr.wikipedia.org/api/rest_v1/page/summary',
            default => 'https://en.wikipedia.org/api/rest_v1/page/summary',
        };

        return rtrim((string) config($configKey, $defaultUrl), '/');
    }

    private function searchBaseUrl(string $locale): string
    {
        $configKey = match ($locale) {
            'sr' => 'services.wikipedia.sr_search_base_url',
            'hr' => 'services.wikipedia.hr_search_base_url',
            default => 'services.wikipedia.search_base_url',
        };
        $defaultUrl = match ($locale) {
            'sr' => 'https://sr.wikipedia.org/w/api.php',
            'hr' => 'https://hr.wikipedia.org/w/api.php',
            default => 'https://en.wikipedia.org/w/api.php',
        };

        return rtrim((string) config($configKey, $defaultUrl), '/');
    }

    private function userAgent(): string
    {
        $appName = trim((string) config('app.name', 'PlantMate'));
        $appUrl = trim((string) config('app.url', 'http://localhost'));

        return sprintf('%s/1.0 (+%s)', $appName !== '' ? $appName : 'PlantMate', $appUrl);
    }

    private function firstSummaryValue(array $summaries, string $key): ?string
    {
        foreach ($summaries as $summary) {
            $value = $summary[$key] ?? null;

            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }

    private function normalizeSummaryDescription(?string $description, string $locale): ?string
    {
        if (!is_string($description) || trim($description) === '') {
            return null;
        }

        return $locale === 'sr'
            ? PlantNameNormalizer::transliterateSerbianToLatin($description)
            : $description;
    }
}

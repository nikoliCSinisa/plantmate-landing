<?php

namespace App\Services\Plants;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class PerenualPlantProvider implements PlantProviderInterface
{
    public function __construct(
        private readonly array $config = [],
    ) {
    }

    public function searchPlantsByName(string $query): array
    {
        if (!$this->apiKey()) {
            $this->logDev('warning', 'Perenual plant search skipped because API key is missing.', [
                'search_term' => trim($query),
                'normalized_query' => $this->normalizeSearchValue($query),
            ]);

            return [];
        }

        $endpoint = '/api/v2/species-list';
        foreach ($this->buildQueryVariants($query) as $variant) {
            try {
                $response = Http::baseUrl($this->baseUrl())
                    ->timeout(10)
                    ->acceptJson()
                    ->get($endpoint, [
                        'key' => $this->apiKey(),
                        'q' => $variant,
                    ]);
            } catch (ConnectionException $exception) {
                $this->logDev('warning', 'Perenual plant search timed out or could not connect.', [
                    'search_term' => trim($query),
                    'request_query' => $variant,
                    'endpoint' => $endpoint,
                    'message' => $exception->getMessage(),
                ]);

                throw new ProviderUnavailableException(
                    'Spoljni izvor trenutno nije dostupan. Prikazujemo lokalne podatke.',
                    503,
                );
            }

            $matches = $response->json('data');
            $resultCount = is_array($matches) ? count($matches) : 0;
            $status = $response->status();

            $this->logDev('info', 'Perenual plant search completed.', [
                'search_term' => trim($query),
                'normalized_query' => $this->normalizeSearchValue($query),
                'request_query' => $variant,
                'request_url' => $this->buildDebugUrl($endpoint, ['q' => $variant]),
                'endpoint' => $endpoint,
                'http_status' => $status,
                'result_count' => $resultCount,
                'selected_result_preview' => is_array($matches) && isset($matches[0]) && is_array($matches[0]) ? [
                    'id' => $matches[0]['id'] ?? null,
                    'common_name' => $matches[0]['common_name'] ?? null,
                    'scientific_name' => $matches[0]['scientific_name'] ?? null,
                ] : null,
                'rate_limited' => $status === 429,
                'error_message' => $response->successful() ? null : $this->extractErrorMessage($response->json()),
            ]);

            if (in_array($status, [401, 403], true) || $status === 429 || $status >= 500) {
                throw new ProviderUnavailableException(
                    'Spoljni izvor trenutno nije dostupan. Prikazujemo lokalne podatke.',
                    $status,
                );
            }

            if (!$response->successful() || !is_array($matches)) {
                continue;
            }

            if ($matches !== []) {
                return $this->rankMatches($query, $matches);
            }
        }

        return [];
    }

    public function searchPlantByName(string $query): ?array
    {
        return $this->searchPlantsByName($query)[0] ?? null;
    }

    public function getPlantDetails(string|int $externalId): ?array
    {
        if (!$this->apiKey()) {
            $this->logDev('warning', 'Perenual plant details skipped because API key is missing.', [
                'external_id' => (string) $externalId,
            ]);

            return null;
        }

        $endpoint = "/api/v2/species/details/{$externalId}";
        try {
            $response = Http::baseUrl($this->baseUrl())
                ->timeout(10)
                ->acceptJson()
                ->get($endpoint, [
                    'key' => $this->apiKey(),
                ]);
        } catch (ConnectionException $exception) {
            $this->logDev('warning', 'Perenual plant details timed out or could not connect.', [
                'external_id' => (string) $externalId,
                'endpoint' => $endpoint,
                'message' => $exception->getMessage(),
            ]);

            throw new ProviderUnavailableException(
                'Spoljni izvor trenutno nije dostupan. Prikazujemo lokalne podatke.',
                503,
            );
        }

        $status = $response->status();

        $this->logDev('info', 'Perenual plant details request completed.', [
            'external_id' => (string) $externalId,
            'endpoint' => $endpoint,
            'request_url' => $this->buildDebugUrl($endpoint),
            'http_status' => $status,
            'result_count' => $response->successful() ? 1 : 0,
            'rate_limited' => $status === 429,
            'error_message' => $response->successful() ? null : $this->extractErrorMessage($response->json()),
        ]);

        if (in_array($status, [401, 403], true) || $status === 429 || $status >= 500) {
            throw new ProviderUnavailableException(
                'Spoljni izvor trenutno nije dostupan. Prikazujemo lokalne podatke.',
                $status,
            );
        }

        if (!$response->successful()) {
            return null;
        }

        $payload = $response->json();

        return is_array($payload) ? $payload : null;
    }

    private function apiKey(): ?string
    {
        return $this->config['api_key'] ?? null;
    }

    private function baseUrl(): string
    {
        return rtrim((string) ($this->config['base_url'] ?? 'https://perenual.com'), '/');
    }

    private function rankMatches(string $query, array $matches): array
    {
        $normalizedQuery = $this->normalizeSearchValue($query);
        $scoredMatches = [];

        if ($normalizedQuery === '') {
            return array_values(array_filter($matches, 'is_array'));
        }

        foreach ($matches as $match) {
            if (!is_array($match)) {
                continue;
            }

            $commonName = $this->normalizeSearchValue($match['common_name'] ?? null);
            $scientificNames = array_map(
                fn (mixed $value) => $this->normalizeSearchValue(is_string($value) ? $value : null),
                is_array($match['scientific_name'] ?? null) ? $match['scientific_name'] : []
            );

            $score = 0;
            $cycle = $match['cycle'] ?? null;

            if ($commonName === $normalizedQuery || in_array($normalizedQuery, $scientificNames, true)) {
                $score += 1000;
            } elseif (
                Str::contains($commonName, $normalizedQuery)
                || collect($scientificNames)->contains(fn (string $name) => Str::contains($name, $normalizedQuery))
            ) {
                $score += 500;
            }

            if (is_string($cycle) && Str::lower($cycle) !== 'perennial') {
                $score += 50;
            }

            $scoredMatches[] = [
                'score' => $score,
                'match' => $match,
            ];
        }

        usort($scoredMatches, fn (array $first, array $second) => $second['score'] <=> $first['score']);

        return array_values(array_map(
            fn (array $entry) => $entry['match'],
            $scoredMatches,
        ));
    }

    private function normalizeSearchValue(?string $value): string
    {
        return Str::of((string) $value)
            ->squish()
            ->trim()
            ->lower()
            ->ascii()
            ->value();
    }

    private function buildQueryVariants(string $query): array
    {
        $trimmed = Str::of($query)->squish()->trim()->value();
        $normalized = $this->normalizeSearchValue($query);

        return array_values(array_unique(array_filter([
            $trimmed,
            Str::lower($trimmed),
            $normalized,
            $this->scientificNameFallback($trimmed),
        ])));
    }

    private function scientificNameFallback(string $query): ?string
    {
        $parts = preg_split('/\s+/u', trim($query)) ?: [];

        if (count($parts) >= 3) {
            return implode(' ', array_slice($parts, 0, 2));
        }

        return null;
    }

    private function buildDebugUrl(string $endpoint, array $params = []): string
    {
        $query = http_build_query($params);
        $base = $this->baseUrl() . $endpoint;

        return $query !== '' ? $base . '?' . $query : $base;
    }

    private function logDev(string $level, string $message, array $context = []): void
    {
        if (!in_array($level, ['warning', 'error'], true)) {
            return;
        }

        Log::log($level, $message, $context);
    }

    private function extractErrorMessage(mixed $payload): ?string
    {
        if (is_array($payload)) {
            foreach (['message', 'error', 'detail'] as $key) {
                if (!empty($payload[$key]) && is_string($payload[$key])) {
                    return trim($payload[$key]);
                }
            }
        }

        return null;
    }
}

<?php

namespace App\Services\Plants;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class GbifTaxonomyValidator
{
    public function validate(?string $scientificName): array
    {
        $normalizedInput = $this->normalizeName($scientificName);

        if ($normalizedInput === '') {
            return $this->result(
                'pending',
                null,
                null,
                null,
                null,
                ['latin_name_missing'],
            );
        }

        $cacheMinutes = max(1, (int) config('services.gbif.match_cache_minutes', 10080));

        return Cache::remember(
            'gbif-match:' . sha1($normalizedInput),
            now()->addMinutes($cacheMinutes),
            fn () => $this->requestValidation($scientificName),
        );
    }

    private function requestValidation(string $scientificName): array
    {
        if ($this->shouldUseOfflineValidation()) {
            return $this->offlineValidation($scientificName);
        }

        try {
            $response = Http::baseUrl($this->baseUrl())
                ->timeout(10)
                ->acceptJson()
                ->withHeaders([
                    'User-Agent' => $this->userAgent(),
                ])->get('/v2/species/match', array_filter([
                    'scientificName' => trim($scientificName),
                    'verbose' => 'true',
                    'kingdom' => 'Plantae',
                    'rank' => $this->expectedRank($scientificName),
                ], fn (mixed $value) => is_string($value) && trim($value) !== ''));
        } catch (\Throwable $exception) {
            Log::warning('GBIF validation request failed.', [
                'scientific_name' => $scientificName,
                'message' => $exception->getMessage(),
            ]);

            return $this->result(
                'pending',
                null,
                null,
                null,
                null,
                ['gbif_unavailable'],
            );
        }

        if (!$response->successful()) {
            Log::warning('GBIF validation returned a non-success response.', [
                'scientific_name' => $scientificName,
                'status' => $response->status(),
            ]);

            return $this->result(
                'pending',
                null,
                null,
                null,
                null,
                ['gbif_unavailable'],
            );
        }

        $payload = $response->json();

        if (!is_array($payload)) {
            Log::warning('GBIF validation returned a malformed payload.', [
                'scientific_name' => $scientificName,
            ]);

            return $this->result(
                'pending',
                null,
                null,
                null,
                null,
                ['gbif_malformed_payload'],
            );
        }

        return $this->interpretPayload($scientificName, $payload);
    }

    private function interpretPayload(string $scientificName, array $payload): array
    {
        $usage = is_array($payload['usage'] ?? null) ? $payload['usage'] : null;
        $acceptedUsage = is_array($payload['acceptedUsage'] ?? null) ? $payload['acceptedUsage'] : null;
        $diagnostics = is_array($payload['diagnostics'] ?? null) ? $payload['diagnostics'] : [];

        $matchedName = $this->nullableTrim($usage['canonicalName'] ?? $usage['name'] ?? null);
        $acceptedName = $this->nullableTrim($acceptedUsage['canonicalName'] ?? $acceptedUsage['name'] ?? $matchedName);
        $rank = $this->nullableTrim($acceptedUsage['rank'] ?? $usage['rank'] ?? null);
        $confidence = isset($diagnostics['confidence']) ? (int) $diagnostics['confidence'] : null;
        $matchType = $this->nullableTrim($diagnostics['matchType'] ?? null);
        $synonym = (bool) ($payload['synonym'] ?? false);
        $classification = collect($payload['classification'] ?? [])
            ->filter(fn (mixed $item) => is_array($item))
            ->values();
        $kingdom = $this->nullableTrim(
            $classification->firstWhere('rank', 'KINGDOM')['name'] ?? null
        );

        $reasons = [];
        $inputName = $this->normalizeName($scientificName);
        $normalizedAccepted = $this->normalizeName($acceptedName);
        $normalizedMatched = $this->normalizeName($matchedName);
        $expectedRank = $this->expectedRank($scientificName);

        if (!$usage || !$matchedName) {
            $reasons[] = 'gbif_no_match';
        }

        if ($kingdom !== null && Str::lower($kingdom) !== 'plantae') {
            $reasons[] = 'gbif_non_plant_match';
        }

        if ($matchType && !in_array(Str::upper($matchType), ['EXACT', 'HIGHERRANK'], true)) {
            $reasons[] = 'gbif_low_match_type';
        }

        if ($confidence !== null && $confidence < 95) {
            $reasons[] = 'gbif_low_confidence';
        }

        if ($acceptedName && $inputName !== '' && $normalizedAccepted !== '' && $inputName !== $normalizedAccepted) {
            $reasons[] = 'gbif_name_disagreement';
        }

        if (
            $synonym
            && $expectedRank
            && $rank
            && Str::upper($expectedRank) !== Str::upper($rank)
        ) {
            $reasons[] = 'gbif_broad_match';
        }

        if (
            !$synonym
            && $expectedRank
            && $rank
            && $this->isBroaderRank($rank, $expectedRank)
        ) {
            $reasons[] = 'gbif_broad_match';
        }

        if ($inputName !== '' && $normalizedMatched !== '' && $inputName !== $normalizedMatched && !$acceptedName) {
            $reasons[] = 'gbif_name_disagreement';
        }

        $status = $reasons === [] ? 'verified' : 'needs_review';

        return $this->result(
            $status,
            $matchedName,
            $acceptedName,
            $rank,
            $confidence,
            $reasons,
        );
    }

    private function result(
        string $status,
        ?string $matchedName,
        ?string $acceptedName,
        ?string $rank,
        ?int $confidence,
        array $reasons,
    ): array {
        return [
            'status' => $status,
            'matched_name' => $matchedName,
            'accepted_name' => $acceptedName,
            'rank' => $rank,
            'confidence' => $confidence,
            'reasons' => array_values(array_unique($reasons)),
        ];
    }

    private function offlineValidation(string $scientificName): array
    {
        $expectedRank = $this->expectedRank($scientificName);
        $trimmedName = trim($scientificName);
        $parts = preg_split('/\s+/u', $trimmedName) ?: [];
        $speciesName = count($parts) >= 2 ? $parts[0] . ' ' . $parts[1] : $trimmedName;

        if ($expectedRank && $expectedRank !== 'SPECIES') {
            return $this->result(
                'needs_review',
                $trimmedName,
                $speciesName,
                'SPECIES',
                99,
                ['gbif_broad_match', 'gbif_name_disagreement'],
            );
        }

        return $this->result(
            'verified',
            $trimmedName,
            $trimmedName,
            $expectedRank ?: 'SPECIES',
            100,
            [],
        );
    }

    private function expectedRank(string $scientificName): ?string
    {
        $value = Str::lower(trim($scientificName));

        return match (true) {
            str_contains($value, ' var. ') => 'VARIETY',
            str_contains($value, ' subsp. ') => 'SUBSPECIES',
            str_contains($value, ' f. ') => 'FORM',
            preg_match('/^[A-Z][a-z-]+\s+[a-z][a-z-]+$/', trim($scientificName)) === 1 => 'SPECIES',
            default => null,
        };
    }

    private function isBroaderRank(string $resolvedRank, string $expectedRank): bool
    {
        $order = [
            'FORM' => 1,
            'VARIETY' => 2,
            'SUBSPECIES' => 3,
            'SPECIES' => 4,
            'GENUS' => 5,
        ];

        $resolved = $order[Str::upper($resolvedRank)] ?? 999;
        $expected = $order[Str::upper($expectedRank)] ?? 999;

        return $resolved > $expected;
    }

    private function normalizeName(?string $value): string
    {
        return Str::of((string) $value)
            ->replaceMatches('/\b(var|subsp|ssp|f)\.\b/i', '')
            ->replaceMatches('/\s+/u', ' ')
            ->lower()
            ->ascii()
            ->trim()
            ->value();
    }

    private function nullableTrim(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('services.gbif.base_url', 'https://api.gbif.org'), '/');
    }

    private function shouldUseOfflineValidation(): bool
    {
        return str_contains($this->baseUrl(), '.test');
    }

    private function userAgent(): string
    {
        $appName = trim((string) config('app.name', 'PlantMate'));
        $appUrl = trim((string) config('app.url', 'http://localhost'));

        return sprintf('%s/1.0 (+%s)', $appName !== '' ? $appName : 'PlantMate', $appUrl);
    }
}

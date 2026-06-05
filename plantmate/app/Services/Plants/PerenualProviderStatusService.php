<?php

namespace App\Services\Plants;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class PerenualProviderStatusService
{
    private const CACHE_KEY = 'providers.perenual.status';

    public function getStatus(): array
    {
        return Cache::remember(
            self::CACHE_KEY,
            now()->addMinutes($this->cacheMinutes()),
            fn () => $this->checkStatus(),
        );
    }

    public function rememberUnavailable(int $statusCode, ?string $message = null): array
    {
        $status = match (true) {
            $statusCode === 429 => 'rate_limited',
            in_array($statusCode, [401, 403], true) => 'invalid_key',
            default => 'unavailable',
        };

        $payload = [
            'provider' => 'perenual',
            'status' => $status,
            'retry_after' => null,
            'checked_at' => now()->toIso8601String(),
            'message' => $message ?: 'Spoljni izvor trenutno nije dostupan. Prikazujemo lokalne podatke.',
        ];

        Cache::put(self::CACHE_KEY, $payload, now()->addMinutes($this->cacheMinutes()));

        return $payload;
    }

    private function checkStatus(): array
    {
        $apiKey = config('plant-providers.providers.perenual.api_key');

        if (!is_string($apiKey) || trim($apiKey) === '') {
            return [
                'provider' => 'perenual',
                'status' => 'invalid_key',
                'retry_after' => null,
                'checked_at' => now()->toIso8601String(),
                'message' => 'Spoljni izvor trenutno nije dostupan. Prikazujemo lokalne podatke.',
            ];
        }

        try {
            $response = Http::baseUrl($this->baseUrl())
                ->timeout(10)
                ->acceptJson()
                ->get('/api/v2/species-list', [
                    'key' => $apiKey,
                    'q' => 'solanum lycopersicum',
                ]);
        } catch (ConnectionException) {
            return [
                'provider' => 'perenual',
                'status' => 'unavailable',
                'retry_after' => null,
                'checked_at' => now()->toIso8601String(),
                'message' => 'Spoljni izvor trenutno nije dostupan. Prikazujemo lokalne podatke.',
            ];
        }

        $statusCode = $response->status();
        $retryAfter = $this->parseRetryAfter($response->header('Retry-After'));
        $body = $response->json();
        $bodyMessage = is_array($body)
            ? strtolower((string) ($body['message'] ?? $body['error'] ?? ''))
            : '';

        if ($statusCode === 429) {
            return [
                'provider' => 'perenual',
                'status' => 'rate_limited',
                'retry_after' => $retryAfter,
                'checked_at' => now()->toIso8601String(),
                'message' => 'Spoljni izvor trenutno nije dostupan. Prikazujemo lokalne podatke.',
            ];
        }

        if (
            in_array($statusCode, [401, 403], true)
            || str_contains($bodyMessage, 'invalid')
            || str_contains($bodyMessage, 'api key')
        ) {
            return [
                'provider' => 'perenual',
                'status' => 'invalid_key',
                'retry_after' => null,
                'checked_at' => now()->toIso8601String(),
                'message' => 'Spoljni izvor trenutno nije dostupan. Prikazujemo lokalne podatke.',
            ];
        }

        if (!$response->successful()) {
            return [
                'provider' => 'perenual',
                'status' => 'unavailable',
                'retry_after' => null,
                'checked_at' => now()->toIso8601String(),
                'message' => 'Spoljni izvor trenutno nije dostupan. Prikazujemo lokalne podatke.',
            ];
        }

        return [
            'provider' => 'perenual',
            'status' => 'available',
            'retry_after' => null,
            'checked_at' => now()->toIso8601String(),
            'message' => null,
        ];
    }

    private function cacheMinutes(): int
    {
        return max(1, (int) config('services.perenual.status_cache_minutes', 15));
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('plant-providers.providers.perenual.base_url', 'https://perenual.com'), '/');
    }

    private function parseRetryAfter(string|array|null $value): ?int
    {
        $header = is_array($value) ? ($value[0] ?? null) : $value;

        if (!is_string($header) || trim($header) === '') {
            return null;
        }

        return ctype_digit(trim($header)) ? (int) trim($header) : null;
    }
}

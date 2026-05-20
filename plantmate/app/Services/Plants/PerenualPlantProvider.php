<?php

namespace App\Services\Plants;

use Illuminate\Support\Facades\Http;

class PerenualPlantProvider implements PlantProviderInterface
{
    public function __construct(
        private readonly array $config = [],
    ) {
    }

    public function searchPlantByName(string $query): ?array
    {
        if (!$this->apiKey()) {
            return null;
        }

        $response = Http::baseUrl($this->baseUrl())
            ->timeout(10)
            ->acceptJson()
            ->get('/api/v2/species-list', [
                'key' => $this->apiKey(),
                'q' => $query,
            ]);

        if (!$response->successful()) {
            return null;
        }

        $matches = $response->json('data');

        if (!is_array($matches)) {
            return null;
        }

        return $matches[0] ?? null;
    }

    public function getPlantDetails(string|int $externalId): ?array
    {
        if (!$this->apiKey()) {
            return null;
        }

        $response = Http::baseUrl($this->baseUrl())
            ->timeout(10)
            ->acceptJson()
            ->get("/api/v2/species/details/{$externalId}", [
                'key' => $this->apiKey(),
            ]);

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
}

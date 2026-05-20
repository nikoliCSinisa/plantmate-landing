<?php

namespace App\Services\Plants;

use App\Models\Plant;

class MockPlantProvider implements PlantProviderInterface
{
    public function __construct(
        private readonly array $config = [],
    ) {
    }

    public function searchPlantByName(string $query): ?array
    {
        $normalizedQuery = Plant::normalizeName($query);

        foreach ($this->plants() as $plant) {
            $commonName = Plant::normalizeName($plant['common_name'] ?? '');
            $scientificNames = array_map(
                static fn (string $name) => Plant::normalizeName($name),
                $plant['scientific_name'] ?? [],
            );

            if (
                $commonName === $normalizedQuery ||
                in_array($normalizedQuery, $scientificNames, true)
            ) {
                return $plant;
            }
        }

        return null;
    }

    public function getPlantDetails(string|int $externalId): ?array
    {
        foreach ($this->plants() as $plant) {
            if ((string) ($plant['id'] ?? '') === (string) $externalId) {
                return $plant;
            }
        }

        return null;
    }

    private function plants(): array
    {
        return $this->config['plants'] ?? [];
    }
}

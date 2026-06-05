<?php

namespace App\Services\Plants;

interface PlantProviderInterface
{
    public function searchPlantsByName(string $query): array;

    public function searchPlantByName(string $query): ?array;

    public function getPlantDetails(string|int $externalId): ?array;
}

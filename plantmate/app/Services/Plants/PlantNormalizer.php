<?php

namespace App\Services\Plants;

class PlantNormalizer
{
    public function normalize(string $provider, array $searchPayload, ?array $detailsPayload = null): array
    {
        return match ($provider) {
            'perenual' => $this->normalizePerenual($searchPayload, $detailsPayload),
            'mock' => $this->normalizeMock($searchPayload, $detailsPayload),
            default => $this->normalizeFallback($searchPayload, $detailsPayload, $provider),
        };
    }

    private function normalizePerenual(array $searchPayload, ?array $detailsPayload): array
    {
        return $this->normalizePerenualLike($searchPayload, $detailsPayload, 'perenual');
    }

    private function normalizeMock(array $searchPayload, ?array $detailsPayload): array
    {
        return $this->normalizePerenualLike($searchPayload, $detailsPayload, 'mock');
    }

    private function normalizePerenualLike(
        array $searchPayload,
        ?array $detailsPayload,
        string $source,
    ): array
    {
        $payload = $detailsPayload ?: $searchPayload;

        return [
            'name' => $payload['common_name']
                ?? $searchPayload['common_name']
                ?? $this->firstString($payload['scientific_name'] ?? [])
                ?? 'Nepoznata biljka',
            'latin_name' => $this->firstString($payload['scientific_name'] ?? $searchPayload['scientific_name'] ?? []),
            'category' => $payload['type'] ?? $searchPayload['type'] ?? null,
            'description' => $this->nullableTrim($payload['description'] ?? $searchPayload['description'] ?? null),
            'sun_requirement' => $this->flattenStringValue($payload['sunlight'] ?? $searchPayload['sunlight'] ?? null),
            'water_requirement' => $payload['watering'] ?? $searchPayload['watering'] ?? null,
            'soil_preference' => $this->flattenStringValue(
                $payload['soil'] ?? $payload['soil_preference'] ?? $searchPayload['soil'] ?? null
            ),
            'companion_good' => $this->normalizeStringList(
                $payload['companion_good'] ?? $payload['companions']['good'] ?? $searchPayload['companion_good'] ?? null
            ),
            'companion_bad' => $this->normalizeStringList(
                $payload['companion_bad'] ?? $payload['companions']['bad'] ?? $searchPayload['companion_bad'] ?? null
            ),
            'rotation_family' => $payload['family'] ?? $searchPayload['family'] ?? null,
            'sowing_months' => $this->normalizeListField($payload['sowing_months'] ?? $searchPayload['sowing_months'] ?? null),
            'harvest_months' => $this->normalizeListField($payload['harvest_months'] ?? $searchPayload['harvest_months'] ?? null),
            'harvest_timing' => $this->nullableTrim($payload['harvest_timing'] ?? $searchPayload['harvest_timing'] ?? null),
            'common_pests' => $this->normalizeListField($payload['common_pests'] ?? $searchPayload['common_pests'] ?? null),
            'common_diseases' => $this->normalizeListField($payload['common_diseases'] ?? $searchPayload['common_diseases'] ?? null),
            'fertilization_notes' => $this->nullableTrim(
                $payload['fertilization_notes'] ?? $searchPayload['fertilization_notes'] ?? null
            ),
            'care_notes' => $this->nullableTrim(
                $payload['care_notes'] ?? $searchPayload['care_notes'] ?? null
            ),
            'image_url' => $this->extractPerenualImageUrl($payload, $searchPayload),
            'reference_url' => $this->nullableTrim($payload['wiki_url'] ?? $searchPayload['wiki_url'] ?? null),
            'source' => $source,
            'external_id' => isset($payload['id']) ? (string) $payload['id'] : null,
        ];
    }

    private function normalizeFallback(array $searchPayload, ?array $detailsPayload, string $provider): array
    {
        $payload = $detailsPayload ?: $searchPayload;

        return [
            'name' => $payload['name'] ?? $payload['common_name'] ?? 'Nepoznata biljka',
            'latin_name' => $payload['latin_name'] ?? null,
            'category' => $payload['category'] ?? null,
            'description' => $payload['description'] ?? null,
            'sun_requirement' => $payload['sun_requirement'] ?? null,
            'water_requirement' => $payload['water_requirement'] ?? null,
            'soil_preference' => $payload['soil_preference'] ?? null,
            'companion_good' => $this->normalizeStringList($payload['companion_good'] ?? null),
            'companion_bad' => $this->normalizeStringList($payload['companion_bad'] ?? null),
            'rotation_family' => $payload['rotation_family'] ?? null,
            'sowing_months' => $this->normalizeListField($payload['sowing_months'] ?? null),
            'harvest_months' => $this->normalizeListField($payload['harvest_months'] ?? null),
            'harvest_timing' => $this->nullableTrim($payload['harvest_timing'] ?? null),
            'common_pests' => $this->normalizeListField($payload['common_pests'] ?? null),
            'common_diseases' => $this->normalizeListField($payload['common_diseases'] ?? null),
            'fertilization_notes' => $this->nullableTrim($payload['fertilization_notes'] ?? null),
            'care_notes' => $this->nullableTrim($payload['care_notes'] ?? null),
            'image_url' => $this->nullableTrim($payload['image_url'] ?? null),
            'reference_url' => $this->nullableTrim($payload['reference_url'] ?? $payload['source_url'] ?? $payload['wikipedia_url'] ?? null),
            'source' => $provider,
            'external_id' => isset($payload['id']) ? (string) $payload['id'] : null,
        ];
    }

    public function normalizeManual(array $attributes): array
    {
        return [
            'name' => trim((string) ($attributes['name'] ?? '')),
            'latin_name' => $this->nullableTrim($attributes['latin_name'] ?? null),
            'category' => $this->nullableTrim($attributes['category'] ?? null),
            'description' => $this->nullableTrim($attributes['description'] ?? null),
            'sun_requirement' => $this->nullableTrim($attributes['sun_requirement'] ?? null),
            'water_requirement' => $this->nullableTrim($attributes['water_requirement'] ?? null),
            'soil_preference' => $this->nullableTrim($attributes['soil_preference'] ?? null),
            'companion_good' => $this->normalizeStringList($attributes['companion_good'] ?? null),
            'companion_bad' => $this->normalizeStringList($attributes['companion_bad'] ?? null),
            'rotation_family' => $this->nullableTrim($attributes['rotation_family'] ?? null),
            'sowing_months' => $this->normalizeListField($attributes['sowing_months'] ?? null),
            'harvest_months' => $this->normalizeListField($attributes['harvest_months'] ?? null),
            'harvest_timing' => $this->nullableTrim($attributes['harvest_timing'] ?? null),
            'common_pests' => $this->normalizeListField($attributes['common_pests'] ?? null),
            'common_diseases' => $this->normalizeListField($attributes['common_diseases'] ?? null),
            'fertilization_notes' => $this->nullableTrim($attributes['fertilization_notes'] ?? null),
            'care_notes' => $this->nullableTrim($attributes['care_notes'] ?? null),
            'image_url' => $this->nullableTrim($attributes['image_url'] ?? null),
            'reference_url' => $this->nullableTrim($attributes['reference_url'] ?? null),
            'source' => $attributes['source'] ?? 'manual',
            'external_id' => $this->nullableTrim($attributes['external_id'] ?? null),
        ];
    }

    private function extractPerenualImageUrl(array $payload, array $searchPayload): ?string
    {
        foreach ([$payload, $searchPayload] as $source) {
            $defaultImage = $source['default_image'] ?? null;

            if (!is_array($defaultImage)) {
                continue;
            }

            foreach (['original_url', 'regular_url', 'medium_url', 'small_url', 'thumbnail'] as $key) {
                $value = $defaultImage[$key] ?? null;

                if (is_string($value) && trim($value) !== '') {
                    return trim($value);
                }
            }
        }

        return null;
    }

    public function normalizeStringList(mixed $value): ?array
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_string($value)) {
            $items = preg_split('/[,\\n]+/', $value) ?: [];

            return array_values(array_filter(array_map(
                fn (string $item) => $this->nullableTrim($item),
                $items,
            )));
        }

        if (is_array($value)) {
            return array_values(array_filter(array_map(function ($item) {
                if (is_string($item)) {
                    return $this->nullableTrim($item);
                }

                if (is_array($item) && isset($item['name']) && is_string($item['name'])) {
                    return $this->nullableTrim($item['name']);
                }

                return null;
            }, $value)));
        }

        return null;
    }

    private function firstString(array $values): ?string
    {
        foreach ($values as $value) {
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }

    private function flattenStringValue(mixed $value): ?string
    {
        if (is_string($value)) {
            return $this->nullableTrim($value);
        }

        if (is_array($value)) {
            $items = $this->normalizeStringList($value);

            return $items ? implode(', ', $items) : null;
        }

        return null;
    }

    private function normalizeListField(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_string($value)) {
            return $this->nullableTrim($value);
        }

        if (is_array($value)) {
            $items = $this->normalizeStringList($value);

            return $items ? json_encode($items, JSON_UNESCAPED_UNICODE) : null;
        }

        return null;
    }

    private function nullableTrim(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }
}

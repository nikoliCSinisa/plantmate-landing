<?php

namespace App\Services\Plants;

use App\Models\Plant;
use App\Models\PlantAlias;
use App\Models\PlantSynonym;
use App\Models\PlantTranslation;
use App\Support\PlantNameNormalizer;
use Illuminate\Support\Facades\DB;

class StarterDictionaryImporter
{
    public function importFromPath(string $path): array
    {
        if (!is_file($path)) {
            throw new \InvalidArgumentException("Dictionary file not found: {$path}");
        }

        $payload = json_decode((string) file_get_contents($path), true);

        if (!is_array($payload) || !is_array($payload['plants'] ?? null)) {
            throw new \InvalidArgumentException('Dictionary JSON is invalid or missing the plants array.');
        }

        $result = [
            'plants_created' => 0,
            'plants_updated' => 0,
            'translations_created' => 0,
            'translations_updated' => 0,
            'aliases_created' => 0,
            'aliases_updated' => 0,
            'skipped_invalid' => 0,
            'warnings' => [],
        ];

        $defaultValidationStatus = is_string($payload['meta']['default_validation_status'] ?? null)
            ? trim((string) $payload['meta']['default_validation_status'])
            : 'pending';

        foreach ($payload['plants'] as $entry) {
            if (!is_array($entry)) {
                $result['skipped_invalid']++;
                continue;
            }

            $latinName = $this->nullableString($entry['latin_name'] ?? null);

            if ($latinName === null) {
                $result['skipped_invalid']++;
                continue;
            }

            DB::transaction(function () use ($entry, $defaultValidationStatus, &$result, $latinName) {
                $translations = is_array($entry['translations'] ?? null) ? $entry['translations'] : [];
                $aliases = is_array($entry['aliases'] ?? null) ? $entry['aliases'] : [];
                $source = $this->nullableString($entry['source'] ?? null) ?? 'plantmate_starter_dictionary_v1';
                $validationStatus = $this->nullableString($entry['validation_status'] ?? null) ?? $defaultValidationStatus;
                $preferredName = $this->resolvePreferredName($translations, $latinName);

                $plant = Plant::query()->firstOrNew([
                    'latin_name' => $latinName,
                ]);
                $wasExisting = $plant->exists;

                if (!$wasExisting) {
                    $plant->fill([
                        'name' => $preferredName,
                        'latin_name' => $latinName,
                        'normalized_name' => Plant::normalizeName($preferredName),
                        'validation_status' => 'pending',
                        'source' => $source,
                    ]);
                } else {
                    if (!$this->nullableString($plant->name)) {
                        $plant->name = $preferredName;
                    }

                    if (in_array($plant->validation_status, [null, '', 'pending'], true)) {
                        $plant->validation_status = $validationStatus;
                    }

                    if (!$this->nullableString($plant->source)) {
                        $plant->source = $source;
                    }
                }

                $plantWasDirty = $plant->isDirty();
                $plant->save();

                if (!$wasExisting) {
                    $result['plants_created']++;
                } elseif ($plantWasDirty) {
                    $result['plants_updated']++;
                }

                foreach ($translations as $locale => $name) {
                    $translationName = $this->nullableString($name);

                    if ($translationName === null || !is_string($locale) || trim($locale) === '') {
                        continue;
                    }

                    $translation = PlantTranslation::query()->firstOrNew([
                        'plant_id' => $plant->id,
                        'locale' => trim($locale),
                    ]);
                    $translationExists = $translation->exists;
                    $translation->name = $translationName;
                    $translation->is_primary = true;
                    $translationDirty = $translation->isDirty();
                    $translation->save();

                    if (!$translationExists) {
                        $result['translations_created']++;
                    } elseif ($translationDirty) {
                        $result['translations_updated']++;
                    }
                }

                foreach ($aliases as $locale => $localeAliases) {
                    if (!is_string($locale) || trim($locale) === '' || !is_array($localeAliases)) {
                        continue;
                    }

                    $locale = trim($locale);
                    $cleanImportedAliases = [];

                    foreach ($localeAliases as $aliasValue) {
                        $alias = $this->nullableString($aliasValue);

                        if ($alias === null) {
                            continue;
                        }

                        $normalizedAlias = PlantNameNormalizer::normalizeSearch($alias);

                        if ($normalizedAlias === '') {
                            continue;
                        }

                        $cleanImportedAliases[$normalizedAlias] = $this->preferredAliasText(
                            $cleanImportedAliases[$normalizedAlias] ?? null,
                            $alias,
                        );

                        $duplicatePlantIds = PlantAlias::query()
                            ->where('locale', $locale)
                            ->where('normalized_alias', $normalizedAlias)
                            ->where('plant_id', '!=', $plant->id)
                            ->pluck('plant_id')
                            ->unique()
                            ->values()
                            ->all();

                        if ($duplicatePlantIds !== []) {
                            $result['warnings'][] = sprintf(
                                'Duplicate normalized alias "%s" (%s) also exists on plant IDs: %s',
                                $normalizedAlias,
                                $locale,
                                implode(', ', $duplicatePlantIds),
                            );
                        }

                        $plantAlias = PlantAlias::query()->firstOrNew([
                            'plant_id' => $plant->id,
                            'locale' => $locale,
                            'normalized_alias' => $normalizedAlias,
                        ]);
                        $aliasExists = $plantAlias->exists;
                        $plantAlias->alias = $this->preferredAliasText(
                            $plantAlias->alias,
                            $alias,
                        );
                        $plantAlias->source = 'dictionary';
                        $aliasDirty = $plantAlias->isDirty();
                        $plantAlias->save();

                        if (!$aliasExists) {
                            $result['aliases_created']++;
                        } elseif ($aliasDirty) {
                            $result['aliases_updated']++;
                        }
                    }

                    if ($cleanImportedAliases !== []) {
                        $this->removeCorruptedAliasesForImportedNames(
                            $plant->id,
                            $locale,
                            $cleanImportedAliases,
                        );
                    }
                }
            });
        }

        $result['warnings'] = array_values(array_unique($result['warnings']));

        return $result;
    }

    /**
     * @param array<string, mixed> $translations
     */
    private function resolvePreferredName(array $translations, string $latinName): string
    {
        foreach (['sr', 'en'] as $locale) {
            $value = $this->nullableString($translations[$locale] ?? null);

            if ($value !== null) {
                return $value;
            }
        }

        $firstTranslation = collect($translations)
            ->map(fn (mixed $value) => $this->nullableString($value))
            ->first(fn (?string $value) => $value !== null);

        return $firstTranslation ?: $latinName;
    }

    private function nullableString(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $trimmed = trim(PlantNameNormalizer::repairDisplayText($value));

        return $trimmed !== '' ? $trimmed : null;
    }

    private function preferredAliasText(?string $existingAlias, string $newAlias): string
    {
        $existing = $this->nullableString($existingAlias);
        $preferredNew = PlantSynonym::normalizeDisplayName($newAlias) ?: $newAlias;

        if ($existing === null) {
            return $preferredNew;
        }

        $preferredExisting = PlantSynonym::normalizeDisplayName($existing) ?: $existing;

        if ($preferredExisting === $preferredNew) {
            return $preferredExisting;
        }

        if ($this->containsSerbianDiacritic($preferredExisting) && !$this->containsSerbianDiacritic($preferredNew)) {
            return $preferredExisting;
        }

        if ($this->containsSerbianDiacritic($preferredNew) && !$this->containsSerbianDiacritic($preferredExisting)) {
            return $preferredNew;
        }

        return mb_strlen($preferredExisting, 'UTF-8') >= mb_strlen($preferredNew, 'UTF-8')
            ? $preferredExisting
            : $preferredNew;
    }

    private function containsSerbianDiacritic(string $value): bool
    {
        return preg_match('/[čćđšžČĆĐŠŽ]/u', $value) === 1;
    }

    /**
     * @param array<string, string> $cleanImportedAliases
     */
    private function removeCorruptedAliasesForImportedNames(
        int $plantId,
        string $locale,
        array $cleanImportedAliases,
    ): void {
        $existingAliases = PlantAlias::query()
            ->where('plant_id', $plantId)
            ->where('locale', $locale)
            ->get();

        foreach ($existingAliases as $existingAlias) {
            $normalizedAlias = (string) $existingAlias->normalized_alias;
            $cleanAlias = $cleanImportedAliases[$normalizedAlias] ?? null;

            if ($cleanAlias === null) {
                continue;
            }

            $currentAlias = $this->nullableString($existingAlias->alias);

            if ($currentAlias === null || !$this->looksCorruptedAlias($currentAlias)) {
                continue;
            }

            if (PlantNameNormalizer::normalizeSearch($cleanAlias) !== $normalizedAlias) {
                continue;
            }

            if (PlantNameNormalizer::normalizeSearch($currentAlias) !== $normalizedAlias) {
                continue;
            }

            if ($this->looksCorruptedAlias($cleanAlias)) {
                continue;
            }

            $existingAlias->delete();
        }
    }

    private function looksCorruptedAlias(string $value): bool
    {
        return preg_match('/[?\x{00C3}\x{00C5}\x{00C4}\x{FFFD}]/u', $value) === 1;
    }
}

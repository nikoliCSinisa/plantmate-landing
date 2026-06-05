<?php

namespace App\Services;

use App\Models\Garden;
use App\Models\GrowingArea;
use App\Models\Plant;
use App\Models\Planting;
use App\Models\Season;
use Illuminate\Support\Collection;

class GardenAwarenessService
{
    public function evaluatePlanting(int $gardenId, int $areaId, int $plantId): array
    {
        return $this->collectEvaluation($gardenId, $areaId, $plantId)['awareness'];
    }

    public function buildSnapshot(int $gardenId, int $areaId, int $plantId): array
    {
        $evaluation = $this->collectEvaluation($gardenId, $areaId, $plantId);

        return [
            'level' => $evaluation['awareness']['level'],
            'title' => $evaluation['awareness']['title'],
            'message' => $evaluation['awareness']['message'],
            'reasons' => $evaluation['awareness']['reasons'],
            'alternatives' => $evaluation['awareness']['alternatives'],
            'generated_at' => now()->toIso8601String(),
            'related_plants' => array_values($evaluation['related_plants']),
            'related_zones' => array_values($evaluation['related_zones']),
        ];
    }

    private function collectEvaluation(int $gardenId, int $areaId, int $plantId, bool $withAlternatives = true): array
    {
        $garden = Garden::query()->findOrFail($gardenId);
        $area = GrowingArea::query()
            ->whereKey($areaId)
            ->where('garden_id', $gardenId)
            ->firstOrFail();
        $plant = Plant::query()->findOrFail($plantId);
        $activeSeason = Season::query()
            ->where('garden_id', $gardenId)
            ->where('status', 'active')
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->first();

        $historicalPlantings = $this->loadHistoricalPlantings($area, $activeSeason);
        $sameAreaActivePlantings = $this->loadSameAreaActivePlantings($area, $plantId);
        $neighborPlantings = $this->loadNeighborActivePlantings($garden, $area, $plantId);

        $reasonMap = [];
        $messageBits = [];
        $relatedPlants = [];
        $relatedZones = [];

        $rotationMatch = $historicalPlantings
            ->firstWhere('plant_id', $plant->id);

        if ($rotationMatch !== null) {
            $reasonMap['rotation'] = true;
            $messageBits[] = sprintf(
                '%s je vec skoro bila u ovoj zoni, pa bi mala promena rasporeda mogla da pomogne zemlji da se odmori.',
                $plant->name
            );
            $relatedPlants[] = $rotationMatch->plant->name;
            $relatedZones[] = $area->name;
        }

        $family = $this->normalizeValue($plant->rotation_family);

        if ($family !== null) {
            $familyMatch = $historicalPlantings->first(function (Planting $planting) use ($family, $plantId) {
                if ($planting->plant_id === $plantId) {
                    return false;
                }

                return $this->normalizeValue($planting->plant?->rotation_family) === $family;
            });

            if ($familyMatch !== null) {
                $reasonMap['family'] = true;
                $messageBits[] = sprintf(
                    'U prethodnoj sezoni ovde je bila biljka iz iste family grupe (%s), pa bi raznovrsniji plodored mogao da bude korisniji.',
                    $familyMatch->plant->rotation_family
                );
                $relatedPlants[] = $familyMatch->plant->name;
                $relatedZones[] = $area->name;
            }
        }

        $sameAreaConflicts = $sameAreaActivePlantings
            ->filter(fn (Planting $planting) => $this->plantsConflict($plant, $planting->plant));

        if ($sameAreaConflicts->isNotEmpty()) {
            $reasonMap['companion'] = true;
            $conflictNames = $sameAreaConflicts
                ->map(fn (Planting $planting) => $planting->plant->name)
                ->unique()
                ->values()
                ->all();

            $messageBits[] = sprintf(
                'U istoj zoni vec rastu %s, a ta kombinacija ponekad zna da bude manje skladna.',
                $this->joinNames($conflictNames)
            );
            $relatedPlants = array_merge($relatedPlants, $conflictNames);
            $relatedZones[] = $area->name;
        }

        $neighborConflicts = $neighborPlantings
            ->filter(fn (Planting $planting) => $this->plantsConflict($plant, $planting->plant));

        if ($neighborConflicts->isNotEmpty()) {
            $reasonMap['proximity'] = true;
            $neighborZones = $neighborConflicts
                ->map(fn (Planting $planting) => $planting->growingArea->name)
                ->unique()
                ->values()
                ->all();
            $neighborNames = $neighborConflicts
                ->map(fn (Planting $planting) => $planting->plant->name)
                ->unique()
                ->values()
                ->all();

            $messageBits[] = sprintf(
                'U susednim zonama (%s) vec su %s, pa bi vredelo ispratiti kako ce deliti prostor.',
                $this->joinNames($neighborZones),
                $this->joinNames($neighborNames)
            );
            $relatedPlants = array_merge($relatedPlants, $neighborNames);
            $relatedZones = array_merge($relatedZones, $neighborZones);
        }

        $reasons = array_keys($reasonMap);
        $alternatives = $withAlternatives
            ? $this->buildAlternatives($gardenId, $areaId, $plantId)
            : [];

        if ($messageBits === []) {
            return [
                'awareness' => [
                    'level' => 'info',
                    'title' => 'Raspored deluje skladno',
                    'message' => 'Za ovu sadnju trenutno nema izrazenih konflikata u zoni ili neposrednom okruzenju. Ipak, vredi pratiti kako ce se raspored razvijati kroz sezonu.',
                    'reasons' => [],
                    'alternatives' => $alternatives,
                ],
                'related_plants' => [],
                'related_zones' => [],
            ];
        }

        return [
            'awareness' => [
                'level' => $this->determineLevel($reasons),
                'title' => 'Vredi proveriti raspored',
                'message' => implode(' ', $messageBits),
                'reasons' => $reasons,
                'alternatives' => $alternatives,
            ],
            'related_plants' => array_values(array_unique(array_filter($relatedPlants))),
            'related_zones' => array_values(array_unique(array_filter($relatedZones))),
        ];
    }

    private function loadHistoricalPlantings(GrowingArea $area, ?Season $activeSeason): Collection
    {
        $referenceYear = $activeSeason?->start_date
            ? (int) $activeSeason->start_date->format('Y')
            : (int) now()->format('Y');

        return Planting::query()
            ->with(['plant', 'season'])
            ->where('growing_area_id', $area->id)
            ->where('status', '!=', 'archived')
            ->where(function ($query) use ($referenceYear, $activeSeason) {
                $query->whereHas('season', function ($seasonQuery) {
                    $seasonQuery->where('status', 'archived');
                })->orWhere('planting_year', '<', $referenceYear);

                if ($activeSeason !== null) {
                    $query->orWhere(function ($nestedQuery) use ($activeSeason) {
                        $nestedQuery
                            ->whereNotNull('season_id')
                            ->where('season_id', '!=', $activeSeason->id);
                    });
                }
            })
            ->orderByDesc('planting_year')
            ->orderByDesc('id')
            ->get();
    }

    private function loadSameAreaActivePlantings(GrowingArea $area, int $plantId): Collection
    {
        return Planting::query()
            ->with('plant')
            ->where('growing_area_id', $area->id)
            ->where('status', 'active')
            ->where('plant_id', '!=', $plantId)
            ->get();
    }

    private function loadNeighborActivePlantings(Garden $garden, GrowingArea $area, int $plantId): Collection
    {
        if ($area->position === null) {
            return collect();
        }

        $neighborIds = GrowingArea::query()
            ->where('garden_id', $garden->id)
            ->whereKeyNot($area->id)
            ->whereNotNull('position')
            ->whereIn('position', [$area->position - 1, $area->position + 1])
            ->pluck('id');

        if ($neighborIds->isEmpty()) {
            return collect();
        }

        return Planting::query()
            ->with(['plant', 'growingArea'])
            ->whereIn('growing_area_id', $neighborIds)
            ->where('status', 'active')
            ->where('plant_id', '!=', $plantId)
            ->get();
    }

    private function buildAlternatives(int $gardenId, int $areaId, int $plantId): array
    {
        $activePlantIdsInArea = Planting::query()
            ->where('growing_area_id', $areaId)
            ->where('status', 'active')
            ->pluck('plant_id')
            ->all();

        return Plant::query()
            ->whereKeyNot($plantId)
            ->orderBy('name')
            ->get()
            ->filter(function (Plant $candidate) use ($gardenId, $areaId) {
                return $this->collectEvaluation($gardenId, $areaId, $candidate->id, false)['awareness']['reasons'] === [];
            })
            ->reject(fn (Plant $candidate) => in_array($candidate->id, $activePlantIdsInArea, true))
            ->take(3)
            ->map(fn (Plant $candidate) => [
                'plant_id' => $candidate->id,
                'name' => $candidate->name,
            ])
            ->values()
            ->all();
    }

    private function plantsConflict(Plant $candidate, ?Plant $existing): bool
    {
        if ($existing === null) {
            return false;
        }

        $candidateAvoids = $this->normalizeList($candidate->companion_bad);
        $existingAvoids = $this->normalizeList($existing->companion_bad);
        $candidateName = $this->normalizeValue($candidate->name);
        $existingName = $this->normalizeValue($existing->name);

        return in_array($existingName, $candidateAvoids, true)
            || in_array($candidateName, $existingAvoids, true);
    }

    private function determineLevel(array $reasons): string
    {
        if ($reasons === []) {
            return 'info';
        }

        if (
            count($reasons) >= 2
            || in_array('companion', $reasons, true)
            || in_array('proximity', $reasons, true)
        ) {
            return 'caution';
        }

        return 'notice';
    }

    private function normalizeList(mixed $values): array
    {
        return collect($values ?? [])
            ->filter(fn ($value) => filled($value))
            ->map(fn ($value) => $this->normalizeValue((string) $value))
            ->filter()
            ->values()
            ->all();
    }

    private function normalizeValue(?string $value): ?string
    {
        if (!filled($value)) {
            return null;
        }

        return Plant::normalizeName($value);
    }

    private function joinNames(array $names): string
    {
        $names = array_values(array_unique(array_filter($names)));

        if (count($names) <= 1) {
            return $names[0] ?? '';
        }

        $last = array_pop($names);

        return implode(', ', $names).' i '.$last;
    }
}

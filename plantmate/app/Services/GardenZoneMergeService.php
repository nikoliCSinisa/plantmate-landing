<?php

namespace App\Services;

use App\Models\GrowingArea;
use App\Models\Planting;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GardenZoneMergeService
{
    public function __construct(
        private readonly GardenAwarenessService $gardenAwarenessService,
    ) {
    }

    public function merge(int $firstAreaId, int $secondAreaId, string $mergedName): GrowingArea
    {
        $mergedName = trim($mergedName);

        if ($firstAreaId === $secondAreaId) {
            throw ValidationException::withMessages([
                'second_area_id' => ['Izaberi dve razlicite zone za spajanje.'],
            ]);
        }

        if ($mergedName === '') {
            throw ValidationException::withMessages([
                'merged_name' => ['Naziv spojene zone je obavezan.'],
            ]);
        }

        return DB::transaction(function () use ($firstAreaId, $secondAreaId, $mergedName) {
            /** @var GrowingArea $primaryArea */
            $primaryArea = GrowingArea::query()->findOrFail($firstAreaId);
            /** @var GrowingArea $secondaryArea */
            $secondaryArea = GrowingArea::query()->findOrFail($secondAreaId);

            if ($primaryArea->garden_id !== $secondaryArea->garden_id) {
                throw ValidationException::withMessages([
                    'second_area_id' => ['Zone moraju pripadati istoj basti.'],
                ]);
            }

            if ($primaryArea->merged_at || $secondaryArea->merged_at) {
                throw ValidationException::withMessages([
                    'second_area_id' => ['Nije moguce spajati zonu koja je vec spojena.'],
                ]);
            }

            $primaryArea->fill([
                'name' => $mergedName,
                'has_space' => $this->resolveHasSpace($primaryArea->has_space, $secondaryArea->has_space),
                'position' => $this->resolveMergedPosition($primaryArea->position, $secondaryArea->position),
            ]);
            $primaryArea->save();

            Planting::query()
                ->where('growing_area_id', $secondaryArea->id)
                ->update(['growing_area_id' => $primaryArea->id]);

            DB::table('notes')
                ->where('growing_area_id', $secondaryArea->id)
                ->update(['growing_area_id' => $primaryArea->id]);

            DB::table('notes')
                ->whereIn('planting_id', function ($query) use ($primaryArea) {
                    $query->select('id')
                        ->from('plantings')
                        ->where('growing_area_id', $primaryArea->id);
                })
                ->where(function ($query) use ($secondaryArea) {
                    $query->whereNull('growing_area_id')
                        ->orWhere('growing_area_id', $secondaryArea->id);
                })
                ->update(['growing_area_id' => $primaryArea->id]);

            $secondaryArea->fill([
                'merged_into_growing_area_id' => $primaryArea->id,
                'merged_at' => now(),
            ]);
            $secondaryArea->save();

            $this->reindexGardenAreaPositions($primaryArea->garden_id);
            $this->refreshGardenAwarenessSnapshots($primaryArea->garden_id);

            return $primaryArea->fresh(['garden', 'plantings.plant', 'plantings.season']);
        });
    }

    private function resolveHasSpace(?bool $primaryHasSpace, ?bool $secondaryHasSpace): ?bool
    {
        if ($primaryHasSpace === false || $secondaryHasSpace === false) {
            return false;
        }

        if ($primaryHasSpace === true || $secondaryHasSpace === true) {
            return true;
        }

        return null;
    }

    private function resolveMergedPosition(?int $primaryPosition, ?int $secondaryPosition): ?int
    {
        $positions = array_values(array_filter([$primaryPosition, $secondaryPosition], fn ($value) => $value !== null));

        if ($positions === []) {
            return null;
        }

        sort($positions);

        return (int) $positions[0];
    }

    private function reindexGardenAreaPositions(int $gardenId): void
    {
        $areas = GrowingArea::query()
            ->where('garden_id', $gardenId)
            ->whereNull('merged_at')
            ->orderByRaw('case when position is null then 1 else 0 end')
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        foreach ($areas as $index => $area) {
            $nextPosition = $index + 1;

            if ($area->position === $nextPosition) {
                continue;
            }

            $area->position = $nextPosition;
            $area->save();
        }
    }

    private function refreshGardenAwarenessSnapshots(int $gardenId): void
    {
        $activePlantings = Planting::query()
            ->with('growingArea')
            ->where('status', 'active')
            ->whereHas('growingArea', function ($query) use ($gardenId) {
                $query
                    ->where('garden_id', $gardenId)
                    ->whereNull('merged_at');
            })
            ->get();

        foreach ($activePlantings as $planting) {
            if (!$planting->growingArea) {
                continue;
            }

            $planting->awareness_snapshot = $this->gardenAwarenessService->buildSnapshot(
                $gardenId,
                $planting->growing_area_id,
                $planting->plant_id,
            );
            $planting->save();
        }
    }
}

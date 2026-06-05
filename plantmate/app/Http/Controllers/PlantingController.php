<?php

namespace App\Http\Controllers;

use App\Models\GrowingArea;
use App\Models\Planting;
use App\Models\Season;
use App\Services\GardenAwarenessService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class PlantingController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = Planting::with(['growingArea.garden', 'plant', 'season']);

        if ($request->filled('garden_id')) {
            $query->whereHas('growingArea', function ($growingAreaQuery) use ($request) {
                $growingAreaQuery->where('garden_id', $request->query('garden_id'));
            });
        }

        return $query->get();
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request, GardenAwarenessService $awarenessService)
    {
        $supportsPlantingYear = Schema::hasColumn('plantings', 'planting_year');

        $validated = $request->validate([
            'growing_area_id' => 'required|exists:growing_areas,id',
            'plant_id' => 'required|exists:plants,id',
            'planting_year' => $supportsPlantingYear
                ? 'nullable|integer|min:2000|max:2100'
                : 'nullable',
            'planted_at' => 'nullable|date',
            'expected_harvest_at' => 'nullable|date',
            'status' => 'nullable|in:active,harvested,failed,archived',
            'notes' => 'nullable|string',
            'season_id' => 'nullable|exists:seasons,id',
        ]);

        if (!$supportsPlantingYear) {
            unset($validated['planting_year']);
        }

        $area = GrowingArea::findOrFail($validated['growing_area_id']);
        $this->validateSeasonGardenConsistency(
            $area,
            $validated['season_id'] ?? null,
        );

        $validated['awareness_snapshot'] = $awarenessService->buildSnapshot(
            $area->garden_id,
            $area->id,
            $validated['plant_id'],
        );

        $planting = Planting::create($validated);

        return response()->json(
            $planting->load(['growingArea', 'plant', 'season']),
            201
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(Planting $planting)
    {
        return $planting->load(['growingArea.garden', 'plant', 'season']);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Planting $planting)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Planting $planting, GardenAwarenessService $awarenessService)
    {
        $previousStatus = $planting->status;
        $supportsPlantingYear = Schema::hasColumn('plantings', 'planting_year');

        $validated = $request->validate([
            'growing_area_id' => 'sometimes|exists:growing_areas,id',
            'plant_id' => 'sometimes|exists:plants,id',
            'season_id' => 'nullable|exists:seasons,id',
            'planting_year' => $supportsPlantingYear
                ? 'nullable|integer|min:2000|max:2100'
                : 'nullable',
            'planted_at' => 'nullable|date',
            'expected_harvest_at' => 'nullable|date',
            'status' => 'sometimes|in:active,harvested,failed,archived',
            'notes' => 'nullable|string',
        ]);

        if (!$supportsPlantingYear) {
            unset($validated['planting_year']);
        }

        $area = array_key_exists('growing_area_id', $validated)
            ? GrowingArea::findOrFail($validated['growing_area_id'])
            : $planting->growingArea()->firstOrFail();
        $seasonId = array_key_exists('season_id', $validated)
            ? $validated['season_id']
            : $planting->season_id;

        $this->validateSeasonGardenConsistency($area, $seasonId);

        $validated['awareness_snapshot'] = $awarenessService->buildSnapshot(
            $area->garden_id,
            $area->id,
            $validated['plant_id'] ?? $planting->plant_id,
        );

        $planting->update($validated);

        if (
            isset($validated['status']) &&
            $validated['status'] !== $previousStatus &&
            in_array($validated['status'], ['harvested', 'archived'], true)
        ) {
            $planting->notes()
                ->where('is_archived', false)
                ->update([
                    'is_archived' => true,
                    'archived_at' => now(),
                ]);
        }

        return response()->json(
            $planting->load(['growingArea', 'plant', 'season'])
        );
    }

    private function validateSeasonGardenConsistency(
        GrowingArea $area,
        ?int $seasonId,
    ): void {
        if ($seasonId === null) {
            return;
        }

        $season = Season::findOrFail($seasonId);

        if ($season->garden_id === $area->garden_id) {
            return;
        }

        throw ValidationException::withMessages([
            'season_id' => [
                'The selected season must belong to the same garden as the growing area.',
            ],
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Planting $planting)
    {
        $planting->notes()->delete();
        $planting->delete();

        return response()->noContent();
    }
}

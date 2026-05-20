<?php

namespace App\Http\Controllers;

use App\Models\Planting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class PlantingController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return Planting::with(['growingArea.garden', 'plant', 'season'])->get();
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
    public function store(Request $request)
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
    public function update(Request $request, Planting $planting)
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

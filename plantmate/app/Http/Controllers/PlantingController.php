<?php

namespace App\Http\Controllers;

use App\Models\Planting;
use Illuminate\Http\Request;

class PlantingController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return Planting::with(['growingArea', 'plant', 'season'])->get();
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
        $validated = $request->validate([
            'growing_area_id' => 'required|exists:growing_areas,id',
            'plant_id' => 'required|exists:plants,id',
            'planted_at' => 'nullable|date',
            'expected_harvest_at' => 'nullable|date',
            'status' => 'nullable|in:active,harvested,failed,archived',
            'notes' => 'nullable|string',
            'season_id' => 'nullable|exists:seasons,id',
        ]);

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
        return $planting->load(['growingArea', 'plant', 'season']);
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
        $validated = $request->validate([
            'growing_area_id' => 'sometimes|exists:growing_areas,id',
            'plant_id' => 'sometimes|exists:plants,id',
            'season_id' => 'nullable|exists:seasons,id',
            'planted_at' => 'nullable|date',
            'expected_harvest_at' => 'nullable|date',
            'status' => 'sometimes|in:active,harvested,failed,archived',
            'notes' => 'nullable|string',
        ]);

        $planting->update($validated);

        return response()->json(
            $planting->load(['growingArea', 'plant', 'season'])
        );
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Planting $planting)
    {
        //
    }
}

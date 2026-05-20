<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\GrowingArea;

class GrowingAreaController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = GrowingArea::with(['garden', 'plantings.plant']);

        if ($request->has('garden_id')) {
            $query->where('garden_id', $request->garden_id);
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
    public function store(Request $request)
    {
        $validated = $request->validate([
            'garden_id' => 'required|exists:gardens,id',
            'name' => 'required|string|max:255',
            'type' => 'required|in:field,bed,greenhouse,other',
            'description' => 'nullable|string',
            'has_space' => 'nullable|boolean',
            'position' => 'nullable|integer',
        ]);

        $area = GrowingArea::create($validated);

        return response()->json($area, 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(GrowingArea $area)
    {
        return $area->load(['plantings.plant', 'plantings.season']);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(GrowingArea $area)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, GrowingArea $area)
    {
        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'type' => 'sometimes|required|in:field,bed,greenhouse,other',
            'description' => 'nullable|string',
            'has_space' => 'nullable|boolean',
            'position' => 'nullable|integer',
        ]);

        $area->update($validated);

        return response()->json(
            $area->load(['garden', 'plantings.plant'])
        );
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(GrowingArea $area)
    {
        //
    }
}

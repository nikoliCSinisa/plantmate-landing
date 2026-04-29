<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Garden;

class GardenController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return Garden::all();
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
            'name' => 'required|string|max:255',
            'location' => 'nullable|string|max:255',
            'garden_type' => 'required|in:classic,raised_beds,mixed',
            'soil_type' => 'nullable|string|max:255',
            'climate_note' => 'nullable|string',
            'size' => 'nullable|numeric',
        ]);

        $garden = Garden::create($validated);

        return response()->json($garden, 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Garden $garden)
    {
        return $garden->load('growingAreas');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Garden $garden)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Garden $garden)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Garden $garden)
    {
        //
    }
}

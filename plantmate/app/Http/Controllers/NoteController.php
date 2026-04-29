<?php

namespace App\Http\Controllers;

use App\Models\Note;
use Illuminate\Http\Request;

class NoteController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = Note::with(['garden', 'growingArea', 'planting', 'season']);

        if ($request->has('garden_id')) {
            $query->where('garden_id', $request->garden_id);
        }

        if ($request->has('growing_area_id')) {
            $query->where('growing_area_id', $request->growing_area_id);
        }

        if ($request->has('season_id')) {
            $query->where('season_id', $request->season_id);
        }

        if ($request->boolean('archived')) {
            $query->whereNotNull('archived_at');
        } else {
            $query->whereNull('archived_at');
        }

        return $query->latest()->get();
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
            'growing_area_id' => 'nullable|exists:growing_areas,id',
            'planting_id' => 'nullable|exists:plantings,id',
            'season_id' => 'nullable|exists:seasons,id',
            'title' => 'nullable|string|max:255',
            'content' => 'required|string',
        ]);

        $note = Note::create($validated);

        return response()->json(
            $note->load(['garden', 'growingArea', 'planting', 'season']),
            201
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(Note $note)
    {
        return $note->load(['garden', 'growingArea', 'planting', 'season']);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Note $note)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Note $note)
    {
        //
    }

    /**
     * Archive note in storage.
     */
    public function archive(Note $note)
    {
        $note->update([
            'archived_at' => now(),
        ]);

        return response()->json($note);
    }

    /**
     * Unarchive note in storage.
     */
    public function unarchive(Note $note)
    {
        $note->update([
            'archived_at' => null,
        ]);

        return response()->json($note);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Note $note)
    {
        //
    }
}

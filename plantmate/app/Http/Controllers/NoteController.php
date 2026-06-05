<?php

namespace App\Http\Controllers;

use App\Models\GrowingArea;
use App\Models\Note;
use App\Models\Planting;
use App\Models\Season;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class NoteController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = Note::with(['garden', 'growingArea', 'planting.plant', 'planting.growingArea', 'planting.season', 'season']);

        if ($request->has('garden_id')) {
            $query->where('garden_id', $request->garden_id);
        }

        if ($request->has('growing_area_id')) {
            $query->where('growing_area_id', $request->growing_area_id);
        }

        if ($request->has('season_id')) {
            $query->where('season_id', $request->season_id);
        }

        if ($request->has('planting_id')) {
            $query->where('planting_id', $request->planting_id);
        }

        if ($request->has('plant_id')) {
            $query->whereHas('planting', function ($plantingQuery) use ($request) {
                $plantingQuery->where('plant_id', $request->plant_id);
            });
        }

        if ($request->boolean('archived')) {
            $query->where('is_archived', true);
        } else {
            $query->where('is_archived', false);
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

        $this->validateGardenScopedReferences(
            $validated['garden_id'],
            $validated['growing_area_id'] ?? null,
            $validated['planting_id'] ?? null,
            $validated['season_id'] ?? null,
        );

        $note = Note::create($validated);

        return response()->json(
            $note->load(['garden', 'growingArea', 'planting.plant', 'planting.growingArea', 'planting.season', 'season']),
            201
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(Note $note)
    {
        return $note->load(['garden', 'growingArea', 'planting.plant', 'planting.growingArea', 'planting.season', 'season']);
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
        $validated = $request->validate([
            'garden_id' => 'sometimes|required|exists:gardens,id',
            'growing_area_id' => 'nullable|exists:growing_areas,id',
            'planting_id' => 'nullable|exists:plantings,id',
            'season_id' => 'nullable|exists:seasons,id',
            'title' => 'nullable|string|max:255',
            'content' => 'sometimes|required|string',
        ]);

        $gardenId = array_key_exists('garden_id', $validated)
            ? $validated['garden_id']
            : $note->garden_id;
        $growingAreaId = array_key_exists('growing_area_id', $validated)
            ? $validated['growing_area_id']
            : $note->growing_area_id;
        $plantingId = array_key_exists('planting_id', $validated)
            ? $validated['planting_id']
            : $note->planting_id;
        $seasonId = array_key_exists('season_id', $validated)
            ? $validated['season_id']
            : $note->season_id;

        $this->validateGardenScopedReferences(
            $gardenId,
            $growingAreaId,
            $plantingId,
            $seasonId,
        );

        $note->update($validated);

        return response()->json(
            $note->load(['garden', 'growingArea', 'planting.plant', 'planting.growingArea', 'planting.season', 'season'])
        );
    }

    /**
     * Archive note in storage.
     */
    public function archive(Note $note)
    {
        $note->update([
            'is_archived' => true,
            'archived_at' => now(),
        ]);

        return response()->json($note->load(['garden', 'growingArea', 'planting.plant', 'planting.growingArea', 'planting.season', 'season']));
    }

    /**
     * Unarchive note in storage.
     */
    public function unarchive(Note $note)
    {
        $note->update([
            'is_archived' => false,
            'archived_at' => null,
        ]);

        return response()->json($note->load(['garden', 'growingArea', 'planting.plant', 'planting.growingArea', 'planting.season', 'season']));
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Note $note)
    {
        $note->delete();

        return response()->noContent();
    }

    private function validateGardenScopedReferences(
        int $gardenId,
        ?int $growingAreaId,
        ?int $plantingId,
        ?int $seasonId,
    ): void {
        if ($growingAreaId !== null) {
            $growingArea = GrowingArea::findOrFail($growingAreaId);

            if ($growingArea->garden_id !== $gardenId) {
                throw ValidationException::withMessages([
                    'growing_area_id' => [
                        'The selected growing area must belong to the same garden as the note.',
                    ],
                ]);
            }
        }

        if ($plantingId !== null) {
            $planting = Planting::with('growingArea')->findOrFail($plantingId);
            $plantingGardenId = $planting->growingArea?->garden_id;

            if ($plantingGardenId !== $gardenId) {
                throw ValidationException::withMessages([
                    'planting_id' => [
                        'The selected planting must belong to the same garden as the note.',
                    ],
                ]);
            }
        }

        if ($seasonId !== null) {
            $season = Season::findOrFail($seasonId);

            if ($season->garden_id !== $gardenId) {
                throw ValidationException::withMessages([
                    'season_id' => [
                        'The selected season must belong to the same garden as the note.',
                    ],
                ]);
            }
        }
    }
}

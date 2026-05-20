<?php

namespace App\Http\Controllers;

use App\Models\Season;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SeasonController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = Season::with('garden')
            ->withCount('plantings')
            ->orderByDesc('start_date');

        if ($request->filled('garden_id')) {
            $query->where('garden_id', $request->query('garden_id'));
        }

        return response()->json($query->get());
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
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'status' => 'nullable|in:active,archived',
        ]);

        $seasonExists = Season::where('garden_id', $validated['garden_id'])
            ->whereRaw('LOWER(name) = ?', [strtolower($validated['name'])])
            ->exists();

        if ($seasonExists) {
            throw ValidationException::withMessages([
                'name' => [
                    'A season with this name already exists for this garden.',
                ],
            ]);
        }

        $validated['status'] = $validated['status'] ?? 'active';

        $season = DB::transaction(function () use ($validated) {
            if ($validated['status'] === 'active') {
                Season::where('garden_id', $validated['garden_id'])
                    ->where('status', 'active')
                    ->update(['status' => 'archived']);
            }

            return Season::create($validated);
        });

        return response()->json(
            $season->load('garden')->loadCount('plantings'),
            201
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(Season $season)
    {
        return response()->json(
            $season->load(['garden', 'plantings.plant', 'plantings.growingArea'])
        );
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Season $season)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Season $season)
    {
        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'status' => 'nullable|in:active,archived',
        ]);

        if (array_key_exists('status', $validated) && $validated['status'] === null) {
            unset($validated['status']);
        }

        $season = DB::transaction(function () use ($season, $validated) {
            if (($validated['status'] ?? null) === 'active') {
                Season::where('garden_id', $season->garden_id)
                    ->where('id', '!=', $season->id)
                    ->where('status', 'active')
                    ->update(['status' => 'archived']);
            }

            if (($validated['status'] ?? null) === 'archived' && $season->status === 'active') {
                $hasOtherActiveSeason = Season::where('garden_id', $season->garden_id)
                    ->where('id', '!=', $season->id)
                    ->where('status', 'active')
                    ->exists();

                if (! $hasOtherActiveSeason) {
                    return response()->json([
                        'message' => 'At least one active season is required for this garden.',
                        'errors' => [
                            'status' => [
                                'At least one active season is required for this garden.',
                            ],
                        ],
                    ], 422);
                }
            }

            $season->update($validated);

            return $season;
        });

        if ($season instanceof \Illuminate\Http\JsonResponse) {
            return $season;
        }

        return response()->json(
            $season->load('garden')->loadCount('plantings')
        );
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Season $season)
    {
        DB::transaction(function () use ($season) {
            $season->plantings()->update(['season_id' => null]);
            $season->delete();
        });

        return response()->json([
            'message' => 'Season deleted successfully.',
        ]);
    }

    public function active(Request $request)
    {
        $query = Season::with('garden')
            ->withCount('plantings')
            ->where('status', 'active');

        if ($request->filled('garden_id')) {
            $query->where('garden_id', $request->query('garden_id'));
        }

        return response()->json($query->first());
    }
}

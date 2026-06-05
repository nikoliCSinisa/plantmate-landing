<?php

namespace App\Http\Controllers;

use App\Models\Note;
use App\Models\Planting;
use App\Services\GardenZoneMergeService;
use Illuminate\Http\Request;
use App\Models\GrowingArea;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GrowingAreaController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = GrowingArea::with(['garden', 'plantings.plant'])
            ->whereNull('merged_at');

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

        $area = GrowingArea::create([
            ...$validated,
            'position' => null,
        ]);

        $this->reorderGardenAreas(
            $area->garden_id,
            $area->id,
            isset($validated['position']) ? (int) $validated['position'] : null,
        );

        return response()->json($area->fresh(['garden', 'plantings.plant']), 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(GrowingArea $area)
    {
        return $area->load(['plantings.plant', 'plantings.season', 'mergedIntoArea']);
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

        $desiredPosition = array_key_exists('position', $validated)
            ? ($validated['position'] !== null ? (int) $validated['position'] : null)
            : null;

        unset($validated['position']);

        $area->update($validated);

        if (array_key_exists('position', $request->all())) {
            $this->reorderGardenAreas($area->garden_id, $area->id, $desiredPosition);
        }

        return response()->json(
            $area->load(['garden', 'plantings.plant'])
        );
    }

    public function merge(Request $request, GardenZoneMergeService $mergeService)
    {
        $validated = $request->validate([
            'first_area_id' => 'required|exists:growing_areas,id',
            'second_area_id' => 'required|exists:growing_areas,id',
            'merged_name' => 'required|string|max:255',
        ]);

        $area = $mergeService->merge(
            (int) $validated['first_area_id'],
            (int) $validated['second_area_id'],
            (string) $validated['merged_name'],
        );

        return response()->json([
            'message' => 'Zone su uspesno spojene.',
            'area' => $area,
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, GrowingArea $area)
    {
        $activeAreaCount = GrowingArea::query()
            ->where('garden_id', $area->garden_id)
            ->whereNull('merged_at')
            ->count();

        if ($activeAreaCount <= 1) {
            throw ValidationException::withMessages([
                'area' => ['Nije moguce obrisati poslednju zonu u basti.'],
            ]);
        }

        $activePlantingsCount = $area->plantings()
            ->where('status', 'active')
            ->count();

        if ($activePlantingsCount > 0) {
            throw ValidationException::withMessages([
                'area' => ['Zona sadrzi aktivne sadnje. Premesti ili arhiviraj sadnje pre brisanja zone.'],
            ]);
        }

        $hasHistoricalData = $area->plantings()->exists()
            || $area->notes()->exists();

        $confirmedHistoricalDelete = filter_var(
            $request->input('confirm_historical', false),
            FILTER_VALIDATE_BOOLEAN,
        );

        if ($hasHistoricalData && !$confirmedHistoricalDelete) {
            return response()->json([
                'message' => 'Ova zona sadrzi istorijske podatke. Brisanjem ce istorijski podaci izgubiti vezu sa zonom.',
                'requires_confirmation' => true,
            ], 409);
        }

        DB::transaction(function () use ($area) {
            Planting::query()
                ->where('growing_area_id', $area->id)
                ->update(['growing_area_id' => null]);

            Note::query()
                ->where('growing_area_id', $area->id)
                ->update(['growing_area_id' => null]);

            $gardenId = $area->garden_id;
            $area->delete();
            $this->reorderGardenAreas($gardenId);
        });

        return response()->json([
            'message' => 'Zona je uspesno obrisana.',
        ]);
    }

    private function reorderGardenAreas(
        int $gardenId,
        ?int $focusAreaId = null,
        ?int $desiredPosition = null,
    ): void {
        $areas = GrowingArea::query()
            ->where('garden_id', $gardenId)
            ->whereNull('merged_at')
            ->orderByRaw('case when position is null then 1 else 0 end')
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->values();

        if ($focusAreaId !== null) {
            $focusIndex = $areas->search(fn (GrowingArea $candidate) => $candidate->id === $focusAreaId);

            if ($focusIndex !== false) {
                $focusArea = $areas->pull($focusIndex);
                $insertIndex = $desiredPosition === null
                    ? $areas->count()
                    : max(0, min($areas->count(), $desiredPosition - 1));

                $areas->splice($insertIndex, 0, [$focusArea]);
            }
        }

        foreach ($areas as $index => $candidate) {
            $nextPosition = $index + 1;

            if ($candidate->position === $nextPosition) {
                continue;
            }

            $candidate->forceFill(['position' => $nextPosition])->save();
        }
    }
}

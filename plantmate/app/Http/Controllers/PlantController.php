<?php

namespace App\Http\Controllers;

use App\Models\Plant;
use App\Services\Plants\PlantImportService;
use Illuminate\Http\Request;

class PlantController extends Controller
{
    public function __construct(
        private readonly PlantImportService $plantImportService,
    ) {
    }

    public function index()
    {
        $query = Plant::query()->orderBy('name');

        if ($search = trim((string) request('search', ''))) {
            $normalizedSearch = Plant::normalizeName($search);

            $query->where(function ($builder) use ($search, $normalizedSearch) {
                $builder
                    ->where('normalized_name', 'like', '%' . $normalizedSearch . '%')
                    ->orWhere('name', 'like', '%' . $search . '%')
                    ->orWhere('latin_name', 'like', '%' . $search . '%');
            });
        }

        return $query->get()->map(fn (Plant $plant) => $this->serializePlant(
            $plant,
            $plant->source === 'manual' ? 'manual' : 'local',
        ));
    }

    public function create()
    {
        //
    }

    public function store(Request $request)
    {
        return $this->manual($request);
    }

    public function search(Request $request)
    {
        $validated = $request->validate([
            'q' => 'required|string|max:255',
        ]);

        $result = $this->plantImportService->resolveSearchResultByName($validated['q']);

        if (!$result) {
            return response()->json([
                'message' => 'Biljka nije pronađena. Možete je dodati ručno.',
                'manual_fallback' => true,
            ], 404);
        }

        return response()->json($this->serializePlant($result->plant, $result->resultSource));
    }

    public function manual(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'latin_name' => 'nullable|string|max:255',
            'category' => 'nullable|string|max:255',
            'sun_requirement' => 'nullable|string|max:255',
            'water_requirement' => 'nullable|string|max:255',
            'soil_preference' => 'nullable|string|max:255',
            'companion_good' => 'nullable',
            'companion_bad' => 'nullable',
            'rotation_family' => 'nullable|string|max:255',
            'source' => 'nullable|string|max:255',
            'external_id' => 'nullable|string|max:255',
        ]);

        $validated['source'] = $validated['source'] ?? 'manual';
        $plant = $this->plantImportService->createManualPlant($validated);

        return response()->json($this->serializePlant($plant, 'manual'), 201);
    }

    public function show(Plant $plant)
    {
        return $this->serializePlant(
            $plant,
            $plant->source === 'manual' ? 'manual' : 'local',
        );
    }

    public function edit(Plant $plant)
    {
        //
    }

    public function update(Request $request, Plant $plant)
    {
        //
    }

    public function destroy(Plant $plant)
    {
        //
    }

    private function serializePlant(Plant $plant, string $resultSource): array
    {
        return [
            ...$plant->toArray(),
            'result_source' => $resultSource,
        ];
    }
}

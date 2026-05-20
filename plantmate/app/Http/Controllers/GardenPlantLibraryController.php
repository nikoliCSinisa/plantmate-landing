<?php

namespace App\Http\Controllers;

use App\Models\GardenPlantLibrary;
use App\Models\Plant;
use App\Services\Plants\PlantImportService;
use Illuminate\Http\Request;

class GardenPlantLibraryController extends Controller
{
    public function __construct(
        private readonly PlantImportService $plantImportService,
    ) {
    }

    public function index(Request $request)
    {
        $validated = $request->validate([
            'garden_id' => 'required|exists:gardens,id',
        ]);

        return GardenPlantLibrary::query()
            ->with('plant')
            ->where('garden_id', $validated['garden_id'])
            ->orderByDesc('is_favorite')
            ->latest()
            ->get()
            ->map(function (GardenPlantLibrary $entry) {
                return [
                    'id' => $entry->id,
                    'library_entry_id' => $entry->id,
                    'garden_id' => $entry->garden_id,
                    'plant_id' => $entry->plant_id,
                    'custom_name' => $entry->custom_name,
                    'notes' => $entry->notes,
                    'is_favorite' => $entry->is_favorite,
                    'plant' => $this->serializePlant(
                        $entry->plant,
                        $entry->plant->source === 'manual' ? 'manual' : 'local',
                    ),
                ];
            })
            ->values();
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'garden_id' => 'required|exists:gardens,id',
            'plant_name' => 'required_without:plant_id|string|max:255',
            'plant_id' => 'nullable|exists:plants,id',
            'latin_name' => 'nullable|string|max:255',
            'category' => 'nullable|string|max:255',
            'sun_requirement' => 'nullable|string|max:255',
            'water_requirement' => 'nullable|string|max:255',
            'soil_preference' => 'nullable|string|max:255',
            'companion_good' => 'nullable',
            'companion_bad' => 'nullable',
            'rotation_family' => 'nullable|string|max:255',
            'custom_name' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
            'is_favorite' => 'nullable|boolean',
        ]);

        $plantResult = $this->plantImportService->resolvePlantForLibraryResult($validated);
        $libraryEntry = $this->plantImportService->addPlantToGardenLibrary(
            $validated['garden_id'],
            $plantResult->plant,
            [
                'custom_name' => $validated['custom_name'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'is_favorite' => $validated['is_favorite'] ?? false,
            ],
        );

        return response()->json(
            [
                ...$libraryEntry->toArray(),
                'plant' => $this->serializePlant($libraryEntry->plant, $plantResult->resultSource),
            ],
            $libraryEntry->wasRecentlyCreated ? 201 : 200
        );
    }

    public function destroy(GardenPlantLibrary $gardenPlantLibrary)
    {
        $gardenPlantLibrary->delete();

        return response()->noContent();
    }

    private function serializePlant(Plant $plant, string $resultSource): array
    {
        return [
            ...$plant->toArray(),
            'result_source' => $resultSource,
        ];
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Garden;
use App\Services\Weather\WeatherService;
use Illuminate\Http\Request;

class WeatherController extends Controller
{
    public function __construct(
        private readonly WeatherService $weatherService,
    ) {
    }

    public function show(Request $request)
    {
        $validated = $request->validate([
            'garden_id' => 'required|exists:gardens,id',
        ]);

        $garden = Garden::findOrFail($validated['garden_id']);

        return response()->json(
            $this->weatherService->getGardenWeather($garden)
        );
    }
}

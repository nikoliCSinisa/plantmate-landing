<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\GardenController;
use App\Http\Controllers\GrowingAreaController;
use App\Http\Controllers\AdminAuthController;
use App\Http\Controllers\AdminPlantController;
use App\Http\Controllers\PlantController;
use App\Http\Controllers\PlantingController;
use App\Http\Controllers\SeasonController;
use App\Http\Controllers\NoteController;
use App\Http\Controllers\ReminderController;
use App\Http\Controllers\GardenPlantLibraryController;
use App\Http\Controllers\ProviderStatusController;
use App\Http\Controllers\WeatherController;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::prefix('admin')->group(function () {
    Route::post('login', [AdminAuthController::class, 'login']);

    Route::middleware(['auth:sanctum', 'plant-admin'])->group(function () {
        Route::get('me', [AdminAuthController::class, 'me']);
        Route::post('logout', [AdminAuthController::class, 'logout']);
        Route::get('dashboard', [AdminPlantController::class, 'dashboard']);
        Route::get('plants/duplicates', [AdminPlantController::class, 'duplicateGroups']);
        Route::post('plants/duplicates/merge', [AdminPlantController::class, 'mergeDuplicates']);
        Route::post('plants/duplicates/{groupKey}/ignore', [AdminPlantController::class, 'ignoreDuplicateGroup']);
        Route::get('plants/duplicates/{groupKey}', [AdminPlantController::class, 'showDuplicateGroup']);
        Route::get('plants/review', [AdminPlantController::class, 'reviewQueue']);
        Route::get('plants/lookup', [AdminPlantController::class, 'lookup']);
        Route::get('plants/{plant}', [AdminPlantController::class, 'show']);
        Route::post('plants/{plant}/suggestions', [AdminPlantController::class, 'fetchSuggestions']);
        Route::patch('plants/{plant}', [AdminPlantController::class, 'update']);
        Route::delete('plants/{plant}', [AdminPlantController::class, 'destroy']);
    });
});

Route::apiResource('gardens', GardenController::class);

Route::post('areas/merge', [GrowingAreaController::class, 'merge']);
Route::apiResource('areas', GrowingAreaController::class);

Route::get('plants/search', [PlantController::class, 'search']);
Route::get('plants/lookup', [PlantController::class, 'lookup']);
Route::post('plants/manual', [PlantController::class, 'manual']);
Route::post('plants/{plant}/refresh-enrichment', [PlantController::class, 'refreshEnrichment']);
Route::apiResource('plants', PlantController::class);
Route::get('providers/perenual/status', [ProviderStatusController::class, 'perenual']);
Route::get('weather', [WeatherController::class, 'show']);
Route::get('garden-plant-library', [GardenPlantLibraryController::class, 'index']);
Route::post('garden-plant-library', [GardenPlantLibraryController::class, 'store']);
Route::patch('garden-plant-library/{gardenPlantLibrary}', [GardenPlantLibraryController::class, 'update']);
Route::delete('garden-plant-library/{gardenPlantLibrary}', [GardenPlantLibraryController::class, 'destroy']);

Route::apiResource('plantings', PlantingController::class);

Route::get('/seasons/active', [SeasonController::class, 'active']);
Route::get('/seasons/{season}/archive-preview', [SeasonController::class, 'archivePreview']);
Route::post('/seasons/{season}/archive', [SeasonController::class, 'archive']);
Route::apiResource('seasons', SeasonController::class);

Route::apiResource('notes', NoteController::class);
Route::patch('notes/{note}/archive', [NoteController::class, 'archive']);
Route::patch('notes/{note}/unarchive', [NoteController::class, 'unarchive']);

Route::apiResource('reminders', ReminderController::class);
Route::patch('reminders/{reminder}/complete', [ReminderController::class, 'complete']);
Route::patch('reminders/{reminder}/uncomplete', [ReminderController::class, 'uncomplete']);

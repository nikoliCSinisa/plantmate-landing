<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\GardenController;
use App\Http\Controllers\GrowingAreaController;
use App\Http\Controllers\PlantController;
use App\Http\Controllers\PlantingController;
use App\Http\Controllers\SeasonController;
use App\Http\Controllers\NoteController;
use App\Http\Controllers\ReminderController;
use App\Http\Controllers\GardenPlantLibraryController;
use App\Http\Controllers\WeatherController;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::apiResource('gardens', GardenController::class);

Route::apiResource('areas', GrowingAreaController::class);

Route::get('plants/search', [PlantController::class, 'search']);
Route::post('plants/manual', [PlantController::class, 'manual']);
Route::apiResource('plants', PlantController::class);
Route::get('weather', [WeatherController::class, 'show']);
Route::get('garden-plant-library', [GardenPlantLibraryController::class, 'index']);
Route::post('garden-plant-library', [GardenPlantLibraryController::class, 'store']);
Route::delete('garden-plant-library/{gardenPlantLibrary}', [GardenPlantLibraryController::class, 'destroy']);

Route::apiResource('plantings', PlantingController::class);

Route::get('/seasons/active', [SeasonController::class, 'active']);
Route::apiResource('seasons', SeasonController::class);

Route::apiResource('notes', NoteController::class);
Route::patch('notes/{note}/archive', [NoteController::class, 'archive']);
Route::patch('notes/{note}/unarchive', [NoteController::class, 'unarchive']);

Route::apiResource('reminders', ReminderController::class);
Route::patch('reminders/{reminder}/complete', [ReminderController::class, 'complete']);
Route::patch('reminders/{reminder}/uncomplete', [ReminderController::class, 'uncomplete']);

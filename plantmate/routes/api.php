<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\GardenController;
use App\Http\Controllers\GrowingAreaController;
use App\Http\Controllers\PlantController;
use App\Http\Controllers\PlantingController;
use App\Http\Controllers\SeasonController;
use App\Http\Controllers\NoteController;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::apiResource('gardens', GardenController::class);

Route::apiResource('areas', GrowingAreaController::class);

Route::apiResource('plants', PlantController::class);

Route::apiResource('plantings', PlantingController::class);

Route::apiResource('seasons', SeasonController::class);

Route::apiResource('notes', NoteController::class);
Route::patch('notes/{note}/archive', [NoteController::class, 'archive']);
Route::patch('notes/{note}/unarchive', [NoteController::class, 'unarchive']);
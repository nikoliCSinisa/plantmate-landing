<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\GardenController;

Route::get('/', function () {
    return view('welcome');
});

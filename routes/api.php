<?php

use App\Http\Controllers\GuestController;
use Illuminate\Support\Facades\Route;

Route::get('w/{slug}/services', [GuestController::class, 'catalog'])->middleware('throttle:90,1');
Route::post('w/{slug}/requests', [GuestController::class, 'api'])->middleware('throttle:30,1');

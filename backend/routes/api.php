<?php

use App\Http\Controllers\AuthController;
use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    return response()->json([
        'status' => 'online',
        'service' => 'Nexus IT API',
    ]);
});

Route::post('/auth/register', [AuthController::class, 'register'])
    ->middleware('throttle:5,1');

Route::get('/auth/me', [AuthController::class, 'me'])
    ->middleware('auth:sanctum');

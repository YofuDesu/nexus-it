<?php

use App\Http\Controllers\AuthController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::post('/api/auth/login', [AuthController::class, 'login'])
    ->middleware('throttle:5,1,login');

Route::post('/api/auth/logout', [AuthController::class, 'logout'])
    ->middleware('auth:web');   

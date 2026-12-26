<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\AuthController;

Route::prefix('v1')->group(function () {

    Route::prefix('auth')->group(function () {

        // Login
        Route::post('/login', [AuthController::class, 'login'])
             ->middleware('throttle:5,1');

        // Authenticated staff routes
        Route::middleware('auth:sanctum')->group(function () {
            Route::post('/logout', [AuthController::class, 'logout']);
            Route::get('/me', [AuthController::class, 'me']);
        });

    });

});
<?php

use Illuminate\Support\Facades\Route;
// Authentication
use App\Http\Controllers\Api\V1\Auth\AuthController;

//Public
use App\Http\Controllers\Api\V1\Public\ServiceCategoryController;
use App\Http\Controllers\Api\V1\Public\ServiceController;
use App\Http\Controllers\Api\V1\Public\ScheduleController;
use App\Http\Controllers\Api\V1\Public\AppointmentController;
use App\Http\Controllers\Api\V1\Public\AppointmentChangeController;
use App\Http\Controllers\Api\V1\Public\ContentPageController;
use App\Http\Controllers\Api\V1\Public\ContactMessageController;
use App\Http\Controllers\Api\V1\Public\StaffController;

//Admin
use App\Http\Controllers\Api\V1\Admin\DashboardController;


Route::prefix('v1')->group(function () {

    // Auth routes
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

    // Public routes
    Route::prefix('public')->group(function () {
        Route::middleware('throttle:60,1,public')->group(function () {
            Route::get('/service-categories', [ServiceCategoryController::class, 'index']);
            Route::get('/services', [ServiceController::class, 'index']);
            Route::get('/services/{slug}', [ServiceController::class, 'show']);
            Route::get('/services/{slug}/availability', [ScheduleController::class, 'availability']);
            Route::get('/pages/{slug}', [ContentPageController::class, 'show']);
        });

        Route::get('/staff', [StaffController::class, 'index']);

        Route::post('/appointments', [AppointmentController::class, 'store'])->middleware('throttle:5,1,book');
        Route::post('/appointments/change-requests', [AppointmentChangeController::class, 'store']);
    
        Route::post('/contact-messages', [ContactMessageController::class, 'store'])->middleware('throttle:3,1,contact');
    });

    //Admin routes
    Route::prefix('admin')->middleware(['auth:sanctum', 'role:Super Admin|Admin',])
    ->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index']);
    });


});
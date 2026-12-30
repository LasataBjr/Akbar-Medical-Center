
<?php

use Illuminate\Support\Facades\Route;

// Authentication
use App\Http\Controllers\Api\V1\Auth\AuthController;

// Public
use App\Http\Controllers\Api\V1\Public\ServiceCategoryController;
use App\Http\Controllers\Api\V1\Public\ServiceController;
use App\Http\Controllers\Api\V1\Public\ScheduleController;
use App\Http\Controllers\Api\V1\Public\AppointmentController;
use App\Http\Controllers\Api\V1\Public\AppointmentChangeController;
use App\Http\Controllers\Api\V1\Public\ContentPageController;
use App\Http\Controllers\Api\V1\Public\ContactMessageController;
use App\Http\Controllers\Api\V1\Public\StaffController;

// Admin
use App\Http\Controllers\Api\V1\Admin\DashboardController;
use App\Http\Controllers\Api\V1\Admin\ServiceCategoryController as AdminServiceCategoryController;
use App\Http\Controllers\Api\V1\Admin\ServiceController as AdminServiceController;
use App\Http\Controllers\Api\V1\Admin\ServiceScheduleController;
use App\Http\Controllers\Api\V1\Admin\ScheduleExceptionController;
use App\Http\Controllers\Api\V1\Admin\StaffController as AdminStaffController;
use App\Http\Controllers\Api\V1\Admin\StaffAccountController;
use App\Http\Controllers\Api\V1\Admin\ContentPageController as AdminContentPageController;
use App\Http\Controllers\Api\V1\Admin\ReportController;
use App\Http\Controllers\Api\V1\Admin\DataExportController;
use App\Http\Controllers\Api\V1\Admin\AuditLogController as AdminAuditLogController;

// Reception
use App\Http\Controllers\Api\V1\Reception\DashboardController as ReceptionDashboardController;

// Developer
use App\Http\Controllers\Api\V1\Developer\DashboardController as DeveloperDashboardController;


Route::prefix('v1')->group(function () {

    // =====================================================
    // AUTHENTICATION
    // =====================================================

    Route::prefix('auth')->group(function () {

        Route::post('/login', [AuthController::class, 'login'])
            ->middleware('throttle:5,1');

        Route::middleware('auth:sanctum')->group(function () {
            Route::post('/logout', [AuthController::class, 'logout']);
            Route::get('/me', [AuthController::class, 'me']);
        });
    });


    // =====================================================
    // PUBLIC
    // =====================================================

    Route::prefix('public')->group(function () {

        Route::middleware('throttle:60,1,public')->group(function () {
            Route::get('/service-categories', [ServiceCategoryController::class, 'index']);

            Route::get('/services', [ServiceController::class, 'index']);

            Route::get('/services/{slug}', [ServiceController::class, 'show']);

            Route::get('/services/{slug}/availability', [ScheduleController::class, 'availability']);

            Route::get('/pages/{slug}', [ContentPageController::class, 'show']);
        });

        Route::get('/staff', [StaffController::class, 'index']);

        Route::post('/appointments', [AppointmentController::class, 'store'])
            ->middleware('throttle:5,1,book');

        // Deferred from the Version 1 scope if the change-request
        // database table is not being implemented.
        // Route::post('/appointments/change-requests', [AppointmentChangeController::class, 'store']);

        Route::post('/contact-messages', [ContactMessageController::class, 'store'])
            ->middleware('throttle:3,1,contact');
    });


    // =====================================================
    // ADMIN - HOSPITAL MANAGEMENT
    // =====================================================

    Route::prefix('admin')
        ->middleware(['auth:sanctum', 'role:Admin'])
        ->group(function () {

            // Dashboard
            Route::get('/dashboard', [DashboardController::class, 'index'])
                ->middleware('permission:view dashboard');


            // -------------------------------------------------
            // SERVICE CATEGORIES
            // -------------------------------------------------

            Route::get('/service-categories', [AdminServiceCategoryController::class, 'index'])
                ->middleware('permission:view service categories');

            Route::post('/service-categories', [AdminServiceCategoryController::class, 'store'])
                ->middleware('permission:create service categories');

            Route::get('/service-categories/{id}', [AdminServiceCategoryController::class, 'show'])
                ->middleware('permission:view service categories');

            Route::put('/service-categories/{id}', [AdminServiceCategoryController::class, 'update'])
                ->middleware('permission:update service categories');

            Route::patch('/service-categories/{id}/deactivate', [AdminServiceCategoryController::class, 'deactivate'])
                ->middleware('permission:deactivate service categories');


            // -------------------------------------------------
            // SERVICES
            // -------------------------------------------------

            Route::get('/services', [AdminServiceController::class, 'index'])
                ->middleware('permission:view services');

            Route::post('/services', [AdminServiceController::class, 'store'])
                ->middleware('permission:create services');

            Route::get('/services/{id}', [AdminServiceController::class, 'show'])
                ->middleware('permission:view services');

            Route::put('/services/{id}', [AdminServiceController::class, 'update'])
                ->middleware('permission:update services');

            Route::patch('/services/{id}/status', [AdminServiceController::class, 'updateStatus'])
                ->middleware('permission:update services');


            // -------------------------------------------------
            // SERVICE SCHEDULES
            // -------------------------------------------------

            Route::get('/service-schedules', [ServiceScheduleController::class, 'index'])
                ->middleware('permission:view schedules');

            Route::post('/service-schedules', [ServiceScheduleController::class, 'store'])
                ->middleware('permission:manage schedules');

            Route::get('/service-schedules/{id}', [ServiceScheduleController::class, 'show'])
                ->middleware('permission:view schedules');

            Route::put('/service-schedules/{id}', [ServiceScheduleController::class, 'update'])
                ->middleware('permission:manage schedules');

            Route::delete('/service-schedules/{id}', [ServiceScheduleController::class, 'destroy'])
                ->middleware('permission:manage schedules');

            Route::post('/service-schedules/generate-slots', [ServiceScheduleController::class, 'generateSlots'])
                ->middleware('permission:manage time slots');


            // -------------------------------------------------
            // SCHEDULE EXCEPTIONS
            // -------------------------------------------------

            Route::get('/schedule-exceptions', [ScheduleExceptionController::class, 'index'])
                ->middleware('permission:view schedules');

            Route::post('/schedule-exceptions', [ScheduleExceptionController::class, 'store'])
                ->middleware('permission:manage schedules');

            Route::get('/schedule-exceptions/{id}', [ScheduleExceptionController::class, 'show'])
                ->middleware('permission:view schedules');

            Route::put('/schedule-exceptions/{id}', [ScheduleExceptionController::class, 'update'])
                ->middleware('permission:manage schedules');

            Route::delete('/schedule-exceptions/{id}', [ScheduleExceptionController::class, 'destroy'])
                ->middleware('permission:manage schedules');


            // -------------------------------------------------
            // PUBLIC STAFF PROFILES
            // -------------------------------------------------

            Route::get('/staff', [AdminStaffController::class, 'index'])
                ->middleware('permission:view staff');

            Route::post('/staff', [AdminStaffController::class, 'store'])
                ->middleware('permission:create staff');

            Route::get('/staff/{id}', [AdminStaffController::class, 'show'])
                ->middleware('permission:view staff');

            Route::put('/staff/{id}', [AdminStaffController::class, 'update'])
                ->middleware('permission:update staff');

            Route::patch('/staff/{id}/deactivate', [AdminStaffController::class, 'deactivate'])
                ->middleware('permission:deactivate staff');


            // -------------------------------------------------
            // RECEPTIONIST LOGIN ACCOUNTS
            // -------------------------------------------------

            Route::get('/staff-accounts', [StaffAccountController::class, 'index'])
                ->middleware('permission:view staff accounts');

            Route::post('/staff-accounts', [StaffAccountController::class, 'store'])
                ->middleware('permission:create staff accounts');

            Route::get('/staff-accounts/{id}', [StaffAccountController::class, 'show'])
                ->middleware('permission:view staff accounts');

            Route::put('/staff-accounts/{id}', [StaffAccountController::class, 'update'])
                ->middleware('permission:update staff accounts');

            Route::patch('/staff-accounts/{id}/deactivate', [StaffAccountController::class, 'deactivate'])
                ->middleware('permission:deactivate staff accounts');


            // -------------------------------------------------
            // WEBSITE CONTENT
            // -------------------------------------------------

            Route::get('/content-pages', [AdminContentPageController::class, 'index'])
                ->middleware('permission:manage content');

            Route::post('/content-pages', [AdminContentPageController::class, 'store'])
                ->middleware('permission:manage content');

            Route::get('/content-pages/{id}', [AdminContentPageController::class, 'show'])
                ->middleware('permission:manage content');

            Route::put('/content-pages/{id}', [AdminContentPageController::class, 'update'])
                ->middleware('permission:manage content');

            Route::patch('/content-pages/{id}/publish', [AdminContentPageController::class, 'publish'])
                ->middleware('permission:manage content');

            Route::patch('/content-pages/{id}/unpublish', [AdminContentPageController::class, 'unpublish'])
                ->middleware('permission:manage content');


            // -------------------------------------------------
            // REPORTS
            // -------------------------------------------------

            Route::get('/reports/appointments', [ReportController::class, 'appointments'])
                ->middleware('permission:view reports');

            Route::get('/reports/patients', [ReportController::class, 'patients'])
                ->middleware('permission:view reports');

            Route::get('/reports/summary', [ReportController::class, 'summary'])
                ->middleware('permission:view reports');


            // -------------------------------------------------
            // DATA EXPORTS
            // -------------------------------------------------

            Route::get('/exports/appointments', [DataExportController::class, 'appointments'])
                ->middleware('permission:export appointments');

            Route::get('/exports/patients', [DataExportController::class, 'patients'])
                ->middleware('permission:export patients');

            Route::get('/exports/reports', [DataExportController::class, 'reports'])
                ->middleware('permission:export reports');


            // -------------------------------------------------
            // OPERATIONAL AUDIT LOGS
            // -------------------------------------------------

            Route::get('/audit-logs', [AdminAuditLogController::class, 'index'])
                ->middleware('permission:view audit logs');

            Route::get('/audit-logs/{id}', [AdminAuditLogController::class, 'show'])
                ->middleware('permission:view audit logs');
        });


    // =====================================================
    // RECEPTION
    // =====================================================

    Route::prefix('reception')
        ->middleware(['auth:sanctum', 'permission:view dashboard'])
        ->group(function () {

            Route::get('/dashboard', [ReceptionDashboardController::class, 'index']);
        });


    // =====================================================
    // DEVELOPER - SUPER ADMIN
    // =====================================================

    Route::prefix('developer')
        ->middleware(['auth:sanctum', 'role:Super Admin'])
        ->group(function () {

            Route::get('/dashboard', [DeveloperDashboardController::class, 'index']);
        });

});

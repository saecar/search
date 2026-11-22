<?php

use App\Http\Controllers\Api\V1\AdminCompanyController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CompanyController;
use App\Http\Controllers\Api\V1\CompanyPortalController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    // -------------------------------------------------------------------------
    // AUTHENTICATION
    // -------------------------------------------------------------------------
    Route::prefix('auth')->group(function () {
        Route::post('register', [AuthController::class, 'register']);
        Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1');
        Route::post('logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');
    });

    Route::middleware('auth:sanctum')->get('me', [AuthController::class, 'me']);

    // -------------------------------------------------------------------------
    // PUBLIC COMPANIES (Verified only)
    // -------------------------------------------------------------------------
    Route::get('companies', [CompanyController::class, 'index']);
    Route::get('companies/{id}', [CompanyController::class, 'show']);

    // -------------------------------------------------------------------------
    // PORTAL PERUSAHAAN (Khusus role perusahaan)
    // -------------------------------------------------------------------------
    Route::middleware(['auth:sanctum', 'role:perusahaan'])->prefix('company')->group(function () {
        Route::get('profile', [CompanyPortalController::class, 'getProfile']);
        Route::put('profile', [CompanyPortalController::class, 'updateProfile']);
        Route::get('job-openings', [CompanyPortalController::class, 'listJobOpenings']);
        Route::post('job-openings', [CompanyPortalController::class, 'storeJobOpening']);
        Route::put('job-openings/{id}', [CompanyPortalController::class, 'updateJobOpening']);
        Route::delete('job-openings/{id}', [CompanyPortalController::class, 'destroyJobOpening']);
    });

    // -------------------------------------------------------------------------
    // ADMIN PORTAL (Khusus role admin)
    // -------------------------------------------------------------------------
    Route::middleware(['auth:sanctum', 'role:admin'])->prefix('admin')->group(function () {
        Route::get('companies', [AdminCompanyController::class, 'index']);
        Route::post('companies/{id}/verify', [AdminCompanyController::class, 'verify']);
    });

    // -------------------------------------------------------------------------
    // AUTOMATION AREA (Khusus akun whitelist)
    // -------------------------------------------------------------------------
    Route::middleware(['auth:sanctum', 'whitelist'])->prefix('automation')->group(function () {
        Route::get('ping', function () {
            return response()->json([
                'message' => 'Automation access granted.',
                'user' => request()->user()?->email,
            ]);
        });
    });
});

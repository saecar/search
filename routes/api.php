<?php

use App\Http\Controllers\Api\V1\AdminCompanyController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\Automation\DraftController;
use App\Http\Controllers\Api\V1\Automation\GoogleAuthController;
use App\Http\Controllers\Api\V1\Automation\ImportController;
use App\Http\Controllers\Api\V1\Automation\MatchController;
use App\Http\Controllers\Api\V1\Automation\QueueStatusController;
use App\Http\Controllers\Api\V1\CompanyController;
use App\Http\Controllers\Api\V1\CompanyPortalController;
use App\Http\Controllers\Api\V1\CvController;
use App\Http\Controllers\Api\V1\JobApplicationController;
use App\Http\Controllers\Api\V1\JobOpeningController;
use App\Http\Controllers\Api\V1\ProfileController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    // -------------------------------------------------------------------------
    // AUTHENTICATION
    // -------------------------------------------------------------------------
    Route::prefix('auth')->group(function () {
        Route::post('register', [AuthController::class, 'register'])->middleware('throttle:register');
        Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');
        Route::post('logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');
    });

    Route::middleware('auth:sanctum')->get('me', [AuthController::class, 'me']);

    // -------------------------------------------------------------------------
    // PUBLIC COMPANIES & JOB OPENINGS (Verified only)
    // -------------------------------------------------------------------------
    Route::get('companies', [CompanyController::class, 'index']);
    Route::get('companies/{id}', [CompanyController::class, 'show']);
    Route::get('job-openings', [JobOpeningController::class, 'index']);

    // -------------------------------------------------------------------------
    // PROFILE (Semua user terotentikasi)
    // -------------------------------------------------------------------------
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('profile', [ProfileController::class, 'show']);
        Route::put('profile', [ProfileController::class, 'update']);
        Route::get('job-applications', [JobApplicationController::class, 'index']);
    });

    // -------------------------------------------------------------------------
    // CV SCAN & JOB APPLY (Khusus pelamar)
    // -------------------------------------------------------------------------
    Route::middleware(['auth:sanctum', 'role:pelamar'])->group(function () {
        Route::post('cv/scan', [CvController::class, 'scan'])->middleware('throttle:ai-operations');
        Route::get('cv/status', [CvController::class, 'status']);
        Route::delete('cv', [CvController::class, 'destroy']);
        Route::post('job-openings/{id}/apply', [JobApplicationController::class, 'apply']);
    });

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
    // GOOGLE OAUTH CALLBACK (Publik / Browser redirect)
    // -------------------------------------------------------------------------
    Route::get('automation/google/callback', [GoogleAuthController::class, 'callback']);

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

        // 1. Imports (Excel/CSV)
        Route::prefix('imports')->group(function () {
            Route::post('preview', [ImportController::class, 'preview'])->middleware('throttle:import-upload');
            Route::get('/', [ImportController::class, 'index']);
            Route::post('/', [ImportController::class, 'store'])->middleware('throttle:import-upload');
            Route::get('{id}', [ImportController::class, 'show']);
        });

        // 2. AI Match & Review
        Route::prefix('matches')->group(function () {
            Route::post('/', [MatchController::class, 'match'])->middleware('throttle:ai-operations');
            Route::get('/', [MatchController::class, 'index']);
            Route::post('bulk-select', [MatchController::class, 'bulkSelect']);
            Route::get('{id}', [MatchController::class, 'show']);
            Route::patch('{id}', [MatchController::class, 'update']);
        });

        // 3. AI Drafts
        Route::prefix('drafts')->group(function () {
            Route::post('generate', [DraftController::class, 'generate'])->middleware('throttle:ai-operations');
            Route::get('/', [DraftController::class, 'index']);
            Route::post('bulk-approve', [DraftController::class, 'bulkApprove']);
            Route::get('{id}', [DraftController::class, 'show']);
            Route::put('{id}', [DraftController::class, 'update']);
            Route::post('{id}/approve', [DraftController::class, 'approve']);
        });

        // 4. Google OAuth (Authenticated actions)
        Route::prefix('google')->group(function () {
            Route::get('redirect', [GoogleAuthController::class, 'redirect']);
            Route::get('status', [GoogleAuthController::class, 'status']);
            Route::delete('disconnect', [GoogleAuthController::class, 'disconnect']);
        });

        // 5. Queue Status & Manual Dispatch
        Route::get('queue-status', [QueueStatusController::class, 'index']);
        Route::post('queue/send-now', [QueueStatusController::class, 'sendNow'])->middleware('throttle:5,1');
    });
});

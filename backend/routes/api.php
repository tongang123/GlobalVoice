<?php

use App\Http\Controllers\Api\AdminStatsController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\TranslateController;
use App\Services\Translation\TranslationManager;
use Illuminate\Support\Facades\Route;

Route::get('/health', function (TranslationManager $manager) {
    $driver = $manager->driver();

    return response()->json([
        'status' => 'ok',
        'provider' => $driver->name(),
        'demo_mode' => $driver->isDemo(),
    ]);
});

Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
    });
});

Route::post('/translate/text', [TranslateController::class, 'translateText']);
Route::post('/translate/document', [TranslateController::class, 'translateDocument']);

Route::middleware(['auth:sanctum', 'admin'])->prefix('admin')->group(function () {
    Route::get('/stats', [AdminStatsController::class, 'index']);
});

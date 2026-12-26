<?php

use App\Http\Controllers\Api\AuthController;
use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    $provider = config('translation.provider', env('TRANSLATION_PROVIDER', 'demo'));
    $hasKey = filled(config('translation.api_key', env('TRANSLATION_API_KEY')));
    $isDemo = $provider === 'demo' || ! $hasKey;

    return response()->json([
        'status' => 'ok',
        'provider' => $isDemo ? 'demo' : $provider,
        'demo_mode' => $isDemo,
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

<?php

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

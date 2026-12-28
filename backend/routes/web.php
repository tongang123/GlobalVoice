<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json([
        'name' => config('app.name', 'LinguaFlow'),
        'status' => 'ok',
        'health' => '/api/health',
    ]);
});

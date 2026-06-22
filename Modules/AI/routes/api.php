<?php

use Illuminate\Support\Facades\Route;
use Modules\AI\Http\Controllers\AIController;

Route::prefix('v1')->group(function () {
    Route::prefix('ai')->group(function () {
        Route::post('/', [AIController::class, 'index']);
        Route::post('/create-test-table', [AIController::class, 'createTestTable']);
    });
});

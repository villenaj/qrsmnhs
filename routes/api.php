<?php

use App\Http\Controllers\Api\ScannerController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes (prefix: /api)
|--------------------------------------------------------------------------
| Used by the SMNHS QR scanner app.
*/

Route::prefix('scanner')->group(function () {
    Route::post('/login', [ScannerController::class, 'login'])->middleware('throttle:10,1');

    Route::middleware(['auth:sanctum', 'abilities:scanner'])->group(function () {
        Route::post('/logout', [ScannerController::class, 'logout']);
        Route::get('/me', [ScannerController::class, 'me']);
        Route::post('/scan', [ScannerController::class, 'scan'])->middleware('throttle:120,1');
        Route::get('/today', [ScannerController::class, 'today']);
    });
});

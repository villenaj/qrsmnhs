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
    Route::post('/login', [ScannerController::class, 'login'])->middleware('throttle:login');

    Route::middleware(['auth:sanctum', 'abilities:scanner'])->group(function () {
        Route::post('/logout', [ScannerController::class, 'logout']);
        Route::get('/me', [ScannerController::class, 'me']);
        Route::post('/scan', [ScannerController::class, 'scan'])->middleware('throttle:scans');
        Route::get('/today', [ScannerController::class, 'today']);
    });
});

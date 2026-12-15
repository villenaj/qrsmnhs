<?php

use App\Http\Controllers\Api\ScannerController;
use Illuminate\Support\Facades\Route;

/*
| API for the SMNHS scanner app. A device is set up with a one-time code from
| the website (Scanner devices) and then uses a token with the "scanner" ability.
*/

Route::prefix('scanner')->group(function () {
    Route::post('/enroll', [ScannerController::class, 'enroll'])->middleware('throttle:login');

    Route::middleware(['auth:sanctum', 'abilities:scanner'])->group(function () {
        Route::post('/logout', [ScannerController::class, 'logout']);
        Route::get('/me', [ScannerController::class, 'me']);
        Route::post('/scan', [ScannerController::class, 'scan'])->middleware('throttle:scans');
        Route::post('/scans/{scanId}/undo', [ScannerController::class, 'undo'])->middleware('throttle:scans');
        Route::get('/today', [ScannerController::class, 'today']);
    });
});

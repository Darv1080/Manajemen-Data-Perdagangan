<?php

use App\Http\Controllers\Api\V1\TradeApiController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    // Public auth token issuer
    Route::post('/auth/token', [TradeApiController::class, 'issueToken']);

    // Public read-only published trade data & analytics
    Route::get('/trade-data', [TradeApiController::class, 'index']);
    Route::get('/trade-data/{tradeRecord}', [TradeApiController::class, 'show']);
    Route::get('/dashboard/summary', [TradeApiController::class, 'dashboardSummary']);
    Route::post('/ai/ask', [TradeApiController::class, 'askAi']);

    // Protected write routes (enforces Sanctum auth + Role middleware!)
    Route::middleware('auth:sanctum')->group(function () {
        Route::middleware('role:operator')->group(function () {
            Route::post('/trade-data', [TradeApiController::class, 'store']);
            Route::put('/trade-data/{tradeRecord}', [TradeApiController::class, 'update']);
        });

        Route::middleware('role:verifikator')->group(function () {
            Route::post('/verification/bulk-approve', [TradeApiController::class, 'bulkApprove']);
            Route::post('/verification/bulk-reject', [TradeApiController::class, 'bulkReject']);
            Route::post('/verification/{version}/approve', [TradeApiController::class, 'approve']);
            Route::post('/verification/{version}/reject', [TradeApiController::class, 'reject']);
        });
    });
});

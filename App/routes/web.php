<?php

use App\Http\Controllers\AiAssistantController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\SimulationController;
use App\Http\Controllers\SqlExplorerController;
use App\Http\Controllers\TradeRecordController;
use App\Http\Controllers\UploadController;
use App\Http\Controllers\VerificationController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.post');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // All authenticated roles (Viewer, Operator, Verifikator)
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/trade-data', [TradeRecordController::class, 'index'])->name('trade-data.index');
    Route::get('/trade-data/{tradeRecord}/history', [TradeRecordController::class, 'history'])->name('trade-data.history');

    Route::get('/sql-explorer', [SqlExplorerController::class, 'index'])->name('sql-explorer.index');
    Route::get('/simulations', [SimulationController::class, 'index'])->name('simulations.index');
    Route::post('/simulations/run/{case}', [SimulationController::class, 'run'])->name('simulations.run');

    Route::get('/ai-assistant', [AiAssistantController::class, 'index'])->name('ai-assistant.index');
    Route::post('/ai-assistant/ask', [AiAssistantController::class, 'ask'])->name('ai-assistant.ask');

    Route::view('/api-docs', 'api-docs.index')->name('api-docs.index');

    // Operator ONLY routes
    Route::middleware('role:operator')->group(function () {
        Route::get('/trade-data/create', [TradeRecordController::class, 'create'])->name('trade-data.create');
        Route::post('/trade-data', [TradeRecordController::class, 'store'])->name('trade-data.store');
        Route::post('/trade-data/check-duplicate', [TradeRecordController::class, 'checkDuplicate'])->name('trade-data.check-duplicate');
        Route::get('/trade-data/{tradeRecord}/revise', [TradeRecordController::class, 'showRevise'])->name('trade-data.revise');
        Route::post('/trade-data/{tradeRecord}/revise', [TradeRecordController::class, 'submitRevise'])->name('trade-data.revise.submit');
        Route::post('/trade-data/versions/{version}/resubmit', [TradeRecordController::class, 'resubmit'])->name('trade-data.versions.resubmit');

        Route::get('/upload', [UploadController::class, 'index'])->name('upload.index');
        Route::get('/upload/template', [UploadController::class, 'downloadTemplate'])->name('upload.template');
        Route::post('/upload/preview', [UploadController::class, 'preview'])->name('upload.preview');
        Route::post('/upload/{batch}/commit', [UploadController::class, 'commit'])->name('upload.commit');
    });

    // Verifikator ONLY routes
    Route::middleware('role:verifikator')->group(function () {
        Route::get('/verification', [VerificationController::class, 'index'])->name('verification.index');
        Route::post('/verification/bulk-approve', [VerificationController::class, 'bulkApprove'])->name('verification.bulk-approve');
        Route::post('/verification/bulk-reject', [VerificationController::class, 'bulkReject'])->name('verification.bulk-reject');
        Route::post('/verification/{version}/approve', [VerificationController::class, 'approve'])->name('verification.approve');
        Route::post('/verification/{version}/reject', [VerificationController::class, 'reject'])->name('verification.reject');
    });

    // Operator & Verifikator routes
    Route::middleware('role:operator,verifikator')->group(function () {
        Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
    });
});

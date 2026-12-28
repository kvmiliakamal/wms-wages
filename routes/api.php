<?php

use App\Http\Controllers\Api\AuthApiController;
use App\Http\Controllers\Api\WorkspaceApiController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\WorkerController;
use App\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', [AuthApiController::class, 'health']);
    Route::post('/login', [AuthApiController::class, 'login'])->middleware('throttle:login');

    Route::middleware('auth.api')->group(function () {
        Route::get('/me', [AuthApiController::class, 'me']);
        Route::post('/logout', [AuthApiController::class, 'logout']);
        Route::post('/logout-all', [AuthApiController::class, 'logoutAll']);

        Route::get('/meta', [WorkspaceApiController::class, 'meta']);
        Route::get('/workspace', [WorkspaceApiController::class, 'workspace']);

        Route::get('/projects', [WorkspaceApiController::class, 'projects']);
        Route::post('/projects', [WorkerController::class, 'saveProject']);

        Route::get('/workers', [WorkspaceApiController::class, 'workers']);
        Route::post('/workers', [WorkerController::class, 'saveWorker']);
        Route::put('/workers/{id}', [WorkerController::class, 'saveWorker']);
        Route::put('/workers/{worker}/photo', [WorkerController::class, 'updatePhoto']);
        Route::get('/workers/{worker}/photo', [WorkerController::class, 'photo'])->name('api.workers.photo');

        Route::get('/reports', [WorkspaceApiController::class, 'reports']);
        Route::get('/reports/{id}', [WorkspaceApiController::class, 'showReport']);
        Route::post('/reports', [ReportController::class, 'save']);
        Route::put('/reports/{id}', [ReportController::class, 'save']);
        Route::delete('/reports/{id}', [ReportController::class, 'destroy']);

        Route::get('/monthly-summary', [WorkspaceController::class, 'monthly']);
        Route::get('/photos/{photo}', [ReportController::class, 'photo'])->name('api.photos.show');
    });
});

<?php

use App\Http\Controllers\Api\AuthApiController;
use App\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', [AuthApiController::class, 'health']);
    Route::post('/login', [AuthApiController::class, 'login'])->middleware('throttle:10,1');

    Route::middleware('auth.api')->group(function () {
        Route::get('/me', [AuthApiController::class, 'me']);
        Route::post('/logout', [AuthApiController::class, 'logout']);
        Route::post('/logout-all', [AuthApiController::class, 'logoutAll']);

        Route::get('/meta', [WorkspaceController::class, 'apiMeta']);
        Route::get('/workspace', [WorkspaceController::class, 'apiWorkspace']);

        Route::get('/projects', [WorkspaceController::class, 'apiProjects']);
        Route::post('/projects', [WorkspaceController::class, 'saveProject']);

        Route::get('/workers', [WorkspaceController::class, 'apiWorkers']);
        Route::post('/workers', [WorkspaceController::class, 'saveWorker']);
        Route::put('/workers/{id}', [WorkspaceController::class, 'saveWorker']);
        Route::put('/workers/{worker}/photo', [WorkspaceController::class, 'updateWorkerPhoto']);
        Route::get('/workers/{worker}/photo', [WorkspaceController::class, 'workerPhoto'])->name('api.workers.photo');

        Route::get('/reports', [WorkspaceController::class, 'apiReports']);
        Route::get('/reports/{id}', [WorkspaceController::class, 'apiReportShow']);
        Route::post('/reports', [WorkspaceController::class, 'saveReport']);
        Route::put('/reports/{id}', [WorkspaceController::class, 'saveReport']);
        Route::delete('/reports/{id}', [WorkspaceController::class, 'deleteReport']);

        Route::get('/monthly-summary', [WorkspaceController::class, 'monthly']);
        Route::get('/photos/{photo}', [WorkspaceController::class, 'photo'])->name('api.photos.show');
    });
});

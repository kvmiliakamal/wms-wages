<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\WorkerController;
use App\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

// Public login routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'show'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
});

// Signed-in workspace routes
Route::middleware(['auth', 'auth.session'])->group(function () {
    Route::get('/', [WorkspaceController::class, 'index'])->name('workspace');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // Workspace data & monthly payroll summary
    Route::get('/workspace/data', [WorkspaceController::class, 'data']);
    Route::get('/workspace/monthly-summary', [WorkspaceController::class, 'monthly']);

    // Daily work reports & activity photos
    Route::post('/workspace/reports', [ReportController::class, 'save']);
    Route::put('/workspace/reports/{id}', [ReportController::class, 'save']);
    Route::delete('/workspace/reports/{id}', [ReportController::class, 'destroy']);
    Route::get('/workspace/photos/{photo}', [ReportController::class, 'photo'])->name('photos.show');

    // Workers, worker photos & projects
    Route::post('/workspace/workers', [WorkerController::class, 'saveWorker']);
    Route::put('/workspace/workers/{id}', [WorkerController::class, 'saveWorker']);
    Route::put('/workspace/workers/{worker}/photo', [WorkerController::class, 'updatePhoto']);
    Route::get('/workspace/workers/{worker}/photo', [WorkerController::class, 'photo'])->name('workers.photo');
    Route::post('/workspace/projects', [WorkerController::class, 'saveProject']);
});

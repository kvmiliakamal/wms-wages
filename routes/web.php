<?php
use App\Http\Controllers\AuthController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;
Route::middleware('guest')->group(function () {
    Route::get('/login',[AuthController::class,'show'])->name('login');
    Route::post('/login',[AuthController::class,'login'])->middleware('throttle:6,1');
});
Route::middleware(['auth','auth.session'])->group(function () {
    Route::get('/',[WorkspaceController::class,'index'])->name('workspace');
    Route::post('/logout',[AuthController::class,'logout'])->name('logout');
    Route::get('/account/credentials',[AccountController::class,'edit'])->name('account.credentials.edit');
    Route::post('/account/credentials',[AccountController::class,'update'])->middleware('throttle:6,1')->name('account.credentials.update');
    Route::get('/workspace/data',[WorkspaceController::class,'data']);
    Route::get('/workspace/monthly-summary',[WorkspaceController::class,'monthly']);
    Route::post('/workspace/reports',[WorkspaceController::class,'saveReport']);
    Route::put('/workspace/reports/{id}',[WorkspaceController::class,'saveReport']);
    Route::delete('/workspace/reports/{id}',[WorkspaceController::class,'deleteReport']);
    Route::post('/workspace/workers',[WorkspaceController::class,'saveWorker']);
    Route::put('/workspace/workers/{id}',[WorkspaceController::class,'saveWorker']);
    Route::put('/workspace/workers/{worker}/photo',[WorkspaceController::class,'updateWorkerPhoto']);
    Route::get('/workspace/workers/{worker}/photo',[WorkspaceController::class,'workerPhoto'])->name('workers.photo');
    Route::post('/workspace/projects',[WorkspaceController::class,'saveProject']);
    Route::get('/workspace/photos/{photo}',[WorkspaceController::class,'photo'])->name('photos.show');
});

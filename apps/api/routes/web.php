<?php

use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\DataController;
use App\Http\Controllers\Admin\ParticipantController;
use App\Http\Controllers\Admin\TeamController;
use App\Http\Middleware\AdminPage;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->middleware(AdminPage::class)->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('/login', [AuthController::class, 'show']);
        Route::post('/login', [AuthController::class, 'login']);
    });

    Route::middleware('auth')->group(function () {
        Route::get('/', [DataController::class, 'dashboard']);
        Route::get('/prehlad', [DataController::class, 'insights']);
        Route::get('/export', [DataController::class, 'export']);
        Route::post('/wipe', [DataController::class, 'wipe']);
        Route::post('/logout', [AuthController::class, 'logout']);

        Route::post('/teams', [TeamController::class, 'store']);
        Route::put('/teams/{team}/name', [TeamController::class, 'rename'])->whereUuid('team');
        Route::put('/teams/{team}/notes', [TeamController::class, 'notes'])->whereUuid('team');
        Route::delete('/teams/{team}', [TeamController::class, 'destroy'])->whereUuid('team');

        Route::put('/participants/{participant}/team', [ParticipantController::class, 'assign'])->whereUuid('participant');
        Route::post('/participants/{participant}/leader', [ParticipantController::class, 'leader'])->whereUuid('participant');
        Route::delete('/participants/{participant}', [ParticipantController::class, 'destroy'])->whereUuid('participant');
    });
});

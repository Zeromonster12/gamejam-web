<?php

use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\DataController;
use App\Http\Controllers\Admin\ParticipantController;
use App\Http\Controllers\Admin\TeamController;
use App\Http\Controllers\RegistrationController;
use App\Http\Middleware\StatefulFrontend;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/registration', [RegistrationController::class, 'show']);
Route::post('/registrations', [RegistrationController::class, 'store']);

Route::prefix('admin')->middleware([StatefulFrontend::class])->group(function () {
    Route::post('/login', [AuthController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);

        Route::get('/overview', [DataController::class, 'overview']);
        Route::get('/export', [DataController::class, 'export']);
        Route::post('/wipe', [DataController::class, 'wipe']);

        Route::post('/teams', [TeamController::class, 'store']);
        Route::put('/teams/{team}/name', [TeamController::class, 'rename'])->whereUuid('team');
        Route::put('/teams/{team}/notes', [TeamController::class, 'notes'])->whereUuid('team');
        Route::delete('/teams/{team}', [TeamController::class, 'destroy'])->whereUuid('team');

        Route::put('/participants/{participant}/team', [ParticipantController::class, 'assign'])->whereUuid('participant');
        Route::post('/participants/{participant}/leader', [ParticipantController::class, 'leader'])->whereUuid('participant');
        Route::delete('/participants/{participant}', [ParticipantController::class, 'destroy'])->whereUuid('participant');
    });
});

Route::get('/health', function () {
    try {
        DB::select('select 1');

        return response()->json(['ok' => true, 'db' => true]);
    } catch (Throwable) {
        return response()->json(['ok' => false, 'db' => false], 503);
    }
});

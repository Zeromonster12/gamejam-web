<?php

use App\Http\Controllers\RegistrationController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/registration', [RegistrationController::class, 'show']);
Route::post('/registrations', [RegistrationController::class, 'store']);

Route::get('/health', function () {
    try {
        DB::select('select 1');

        return response()->json(['ok' => true, 'db' => true]);
    } catch (Throwable) {
        return response()->json(['ok' => false, 'db' => false], 503);
    }
});

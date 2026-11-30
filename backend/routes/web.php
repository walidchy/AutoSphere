<?php

use App\Http\Controllers\SessionController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1/auth')->group(function () {
    Route::post('login', [SessionController::class, 'login'])->middleware('throttle:login');
    Route::post('register', [SessionController::class, 'register'])->middleware('throttle:registration');
    Route::post('logout', [SessionController::class, 'logout'])->middleware('auth');
});

<?php

use App\Http\Controllers\SessionController;
use App\Http\Controllers\AccountRecoveryController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1/auth')->group(function () {
    Route::post('login', [SessionController::class, 'login'])->middleware('throttle:login');
    Route::post('register', [SessionController::class, 'register'])->middleware('throttle:registration');
    Route::post('logout', [SessionController::class, 'logout'])->middleware('auth');
    Route::post('forgot-password', [AccountRecoveryController::class, 'forgot'])->middleware('throttle:account-mail');
    Route::post('reset-password', [AccountRecoveryController::class, 'reset'])->middleware('throttle:account-mail');
    Route::get('verify-email/{id}/{hash}', [AccountRecoveryController::class, 'verify'])->whereNumber('id')
        ->middleware(['signed', 'throttle:account-mail'])->name('account.email.verify');
});

<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\OtpPasswordResetController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\RegisteredUserController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('register', [RegisteredUserController::class, 'create'])
        ->name('register');

    Route::post('register', [RegisteredUserController::class, 'store']);

    Route::get('login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    Route::post('login', [AuthenticatedSessionController::class, 'store']);

    Route::get('forgot-password', [OtpPasswordResetController::class, 'create'])
        ->name('password.request');

    Route::post('forgot-password', [OtpPasswordResetController::class, 'store'])
        ->middleware('throttle:otp-request')->name('password.email');

    Route::get('verify-otp', [OtpPasswordResetController::class, 'verify'])
        ->name('password.verify.otp');

    Route::post('verify-otp', [OtpPasswordResetController::class, 'confirmOtp'])
        ->middleware('throttle:otp-verify')->name('password.confirm.otp');

    Route::get('reset-password-otp', [OtpPasswordResetController::class, 'reset'])
        ->name('password.reset.otp');

    Route::post('reset-password-otp', [OtpPasswordResetController::class, 'update'])
        ->name('password.store.otp');
});

Route::middleware('auth')->group(function () {
    Route::get('confirm-password', [ConfirmablePasswordController::class, 'show'])
        ->name('password.confirm');

    Route::post('confirm-password', [ConfirmablePasswordController::class, 'store']);

    Route::put('password', [PasswordController::class, 'update'])->name('password.update')->middleware(['fitur:profil', 'permission:profil,Ubah']);

    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');
});

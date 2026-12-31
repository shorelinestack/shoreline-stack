<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\PasswordController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/security', [\App\Http\Controllers\CustomerSecurityController::class, 'show']);
    Route::post('/security/code', [\App\Http\Controllers\CustomerSecurityController::class, 'verify'])
        ->middleware('throttle:5,1,customer-factor:');
    Route::put('/profile/organization', [\App\Http\Controllers\OrganizationController::class, 'save']);
    Route::get('/profile', [AccountController::class, 'show'])->name('profile');
    Route::patch('/profile', [AccountController::class, 'update'])->middleware('throttle:10,1,profile:');
    Route::put('/profile/password', [PasswordController::class, 'update'])->middleware('throttle:5,1,change-password:');
    Route::redirect('/email/verify', '/profile')->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [AccountController::class, 'verificationPage'])
        ->middleware(['signed', 'throttle:10,1,verify:'])->name('verification.verify');
    Route::post('/email/verify/{id}/{hash}', [AccountController::class, 'verify'])
        ->middleware(['signed', 'throttle:10,1,verify-submit:']);
    Route::post('/email/verification-notification', [AccountController::class, 'resend'])
        ->middleware('throttle:3,1,resend:')->name('verification.send');
});

Route::middleware('guest')->group(function () {
    Route::get('/forgot-password', [PasswordController::class, 'requestLink'])->name('password.request');
    Route::post('/forgot-password', [PasswordController::class, 'sendLink'])
        ->middleware('throttle:5,1,forgot:')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordController::class, 'reset'])
        ->middleware('throttle:5,1,reset:')->name('password.store');
});

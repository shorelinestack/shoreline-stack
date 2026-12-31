<?php

use App\Http\Controllers\InquiryController;
use App\Http\Middleware\AdminAccess;
use Illuminate\Support\Facades\Route;

Route::middleware(AdminAccess::class)->prefix('admin/inquiries/{id}')->whereNumber('id')
    ->controller(InquiryController::class)->group(function () {
        Route::get('/', 'show');
        Route::post('/customer', 'customer');
        Route::post('/notes', 'note');
        Route::post('/reply', 'reply')->middleware('throttle:10,1,inquiry-reply:');
    });

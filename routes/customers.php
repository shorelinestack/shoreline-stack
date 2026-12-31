<?php

use App\Http\Controllers\CustomerController;
use App\Http\Middleware\AdminAccess;
use Illuminate\Support\Facades\Route;

Route::middleware(AdminAccess::class)->prefix('admin/customers')->controller(CustomerController::class)->group(function () {
    Route::get('/{id}', 'show')->whereNumber('id')->name('admin.customer');
    Route::patch('/{id}/notes', 'notes')->whereNumber('id');
});

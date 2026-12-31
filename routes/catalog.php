<?php

use App\Http\Controllers\CatalogController;
use App\Http\Middleware\AdminAccess;
use Illuminate\Support\Facades\Route;

Route::middleware(AdminAccess::class)->prefix('admin/catalog')->controller(CatalogController::class)->group(function () {
    Route::get('/', 'index')->name('admin.catalog');
    Route::post('/', 'save');
    Route::patch('/{id}', 'save')->whereNumber('id');
    Route::patch('/{id}/availability', 'availability')->whereNumber('id');
});

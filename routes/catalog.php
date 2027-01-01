<?php

use App\Http\Controllers\CatalogController;
use App\Http\Middleware\AdminAccess;
use Illuminate\Support\Facades\Route;

Route::middleware(AdminAccess::class)->prefix('admin/catalog')->controller(CatalogController::class)->group(function () {
    Route::get('/', 'index')->name('admin.catalog');
    Route::post('/discounts','discount');
    Route::delete('/discounts/{id}','archiveDiscount')->whereNumber('id');
    Route::put('/customers/{id}/discounts','defaults')->whereNumber('id');
    Route::post('/', 'save');
    Route::patch('/{id}', 'save')->whereNumber('id');
    Route::patch('/{id}/availability', 'availability')->whereNumber('id');
});

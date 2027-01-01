<?php

use App\Http\Controllers\AdminController;
use App\Http\Middleware\AdminAccess;
use Illuminate\Support\Facades\Route;

Route::middleware(AdminAccess::class)->prefix('admin')->controller(AdminController::class)->group(function () {
    Route::get('/webhooks', 'webhooks');
    Route::post('/webhooks/{id}/review', 'reviewWebhook')->whereNumber('id');
    Route::post('/webhooks/{id}/retry', 'retryWebhook')->whereNumber('id');
    Route::post('/invoice-drafts/{id}/stripe-preview', [\App\Http\Controllers\InvoiceDraftController::class,'stripePreview'])
        ->whereNumber('id')->middleware('throttle:10,1');
    Route::post('/invoice-drafts/{id}/cancel', [\App\Http\Controllers\InvoiceDraftController::class,'cancel'])->whereNumber('id');
    Route::post('/invoice-drafts/{id}/record', [\App\Http\Controllers\InvoiceDraftController::class,'record'])->whereNumber('id');
    Route::post('/invoice-drafts', [\App\Http\Controllers\InvoiceDraftController::class, 'save']);
    Route::patch('/invoice-drafts/{id}', [\App\Http\Controllers\InvoiceDraftController::class, 'save'])->whereNumber('id');
    Route::get('/invoice-tax.csv', 'taxExport');
    Route::get('/', 'index')->name('admin');
    Route::put('/settings/access', [\App\Http\Controllers\CustomerSecurityController::class, 'access'])
        ->middleware('throttle:5,1,admin-security:');
    Route::put('/settings/security', [\App\Http\Controllers\CustomerSecurityController::class, 'settings'])
        ->middleware('throttle:5,1,admin-security:');
    Route::get('/{section}', 'ledger')->whereIn('section', ['estimates','projects','invoices','payments','settings']);
    Route::post('/customers', 'saveCustomer');
    Route::put('/customers/{customer}/organization', [\App\Http\Controllers\OrganizationController::class, 'save'])->whereNumber('customer');
    Route::delete('/customers/{customer}/organization/{organization}', [\App\Http\Controllers\OrganizationController::class, 'revert'])->whereNumber(['customer', 'organization']);
    Route::patch('/customers/{id}', 'saveCustomer')->whereNumber('id');
    Route::patch('/inquiries/{id}', 'updateInquiry')->whereNumber('id');
});

<?php

use App\Http\Controllers\InvoiceDraftController;
use App\Http\Middleware\DraftAccess;
use Illuminate\Support\Facades\Route;

Route::get('/status', [\App\Http\Controllers\StatusController::class, 'json']);

Route::post('/stripe/webhook', \App\Http\Controllers\StripeWebhookController::class);
Route::post('/resend/webhook', \App\Http\Controllers\ResendWebhookController::class);

Route::prefix('v1')->middleware([DraftAccess::class, 'throttle:60,1,drafts:'])
    ->controller(InvoiceDraftController::class)->group(function () {
        Route::get('/services', 'services');
        Route::get('/projects/{project}', 'project')->whereNumber('project');
        Route::get('/invoice-drafts', 'index');
        Route::get('/invoice-drafts/{id}', 'show')->whereNumber('id');
        Route::post('/invoice-drafts', 'save');
        Route::patch('/invoice-drafts/{id}', 'save')->whereNumber('id');
    });

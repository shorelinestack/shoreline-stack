<?php

use App\Http\Controllers\WorkController;
use App\Http\Middleware\AdminAccess;
use Illuminate\Support\Facades\Route;

Route::prefix('work')->middleware('auth')->controller(WorkController::class)->group(function () {
    Route::get('/invoices/{kind}/{id}/print', 'printInvoice')->whereIn('kind', ['issued','covered'])->whereNumber('id');
    Route::get('/', 'index')->name('work');
    Route::post('/estimates/{estimate}/decision', 'decide')->whereNumber('estimate');

    Route::middleware(AdminAccess::class)->group(function () {
        Route::match(['get', 'patch'], '/projects/{project}/sensitive-data', 'sensitiveData')->whereNumber('project');
        Route::patch('/projects/{project}', 'details')->whereNumber('project');
        Route::post('/projects', 'createProject');
        Route::post('/estimates', 'sendEstimate');
        Route::post('/projects/{project}/updates', 'updateProject')->whereNumber('project');
        Route::post('/projects/{project}/payments', 'requestPayment')->whereNumber('project');
        Route::post('/payments/{payment}/paid', 'markPaid')->whereNumber('payment');
    });
});

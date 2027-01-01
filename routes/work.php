<?php

use App\Http\Controllers\WorkController;
use App\Http\Middleware\AdminAccess;
use Illuminate\Support\Facades\Route;

Route::prefix('work')->middleware('auth')->controller(WorkController::class)->group(function () {
    Route::get('/invoices/{kind}/{id}/print', 'printInvoice')->whereIn('kind', ['issued','covered'])->whereNumber('id');
    Route::get('/', 'index')->name('work');
    Route::get('/estimates/{estimate}', 'estimateDetail')->whereNumber('estimate')->name('estimates.show');
    Route::post('/estimates/{estimate}/decision', 'decide')->whereNumber('estimate');

    Route::middleware(AdminAccess::class)->group(function () {
        Route::get('/projects/create', 'index')->name('projects.create');
        Route::get('/projects/link', 'index')->name('projects.link');
        Route::get('/estimates/create', 'index')->name('estimates.create');
        Route::post('/inquiries/{id}/estimate', 'beginEstimate')->whereNumber('id');
        Route::post('/projects/link', 'linkProject');
        Route::match(['get', 'patch'], '/projects/{project}/sensitive-data', 'sensitiveData')->whereNumber('project');
        Route::patch('/projects/{project}/tasks/{task}', 'taskStatus')->whereNumber(['project','task']);
        Route::patch('/projects/{project}', 'details')->whereNumber('project');
        Route::post('/projects', 'createProject');
        Route::post('/estimates/{estimate}/convert', 'convert')->whereNumber('estimate');
        Route::post('/estimates/drafts', 'saveEstimateDraft');
        Route::post('/estimates', 'sendEstimate');
        Route::post('/projects/{project}/updates', 'updateProject')->whereNumber('project');
        Route::post('/projects/{project}/payments', 'requestPayment')->whereNumber('project');
        Route::post('/payments/{payment}/paid', 'markPaid')->whereNumber('payment');
    });
});

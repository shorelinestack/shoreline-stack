<?php

use App\Http\Controllers\ProjectCollaborationController;
use App\Http\Middleware\AdminAccess;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('work/projects/{project}')->whereNumber('project')
    ->controller(ProjectCollaborationController::class)->group(function () {
        Route::post('/comments', 'comment');
        Route::middleware(AdminAccess::class)->group(function () {
            Route::patch('/links', 'links');
            Route::post('/milestones', 'milestone');
            Route::patch('/milestones/{milestone}', 'milestone')->whereNumber('milestone');
        });
    });

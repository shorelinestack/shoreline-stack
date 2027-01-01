<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->app['mail.manager']->extend('graph', static fn (array $config) =>
            new \App\Mail\GraphTransport($config)
        );

        \Inertia\Inertia::share('inquiryOnly', fn () => (\App\Services\CustomerSecurity::accessMode() === 'inquiry'));
        \Inertia\Inertia::share('existingOnly', fn () => \App\Services\CustomerSecurity::accessMode() === 'existing');
        \Inertia\Inertia::share('customerNav', function () {
            $user = request()->user();
            return $user && !$user->is_admin && request()->is('profile', 'work', 'requests')
                ? $user->only('name') : null;
        });
        \Inertia\Inertia::share('studio', function () {
            $user = request()->user();
            if (!$user?->is_admin || !request()->is('admin', 'admin/*', 'work', 'profile', 'requests')) {
                return null;
            }
            return [
                'name' => $user->name,
                'new' => \Illuminate\Support\Facades\DB::table('inquiries')->where('status', 'new')->count(),
            ];
        });
    }
}

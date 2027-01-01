<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('status') && !$request->user()) return $next($request);
        $mode = \App\Services\CustomerSecurity::accessMode();
        if ($mode === 'existing' && $request->is('signup')) {
            return $request->isMethod('GET') ? redirect('/login') : response('Registration is closed.', 403);
        }
        if ($mode === 'inquiry') {
            if ($request->user() && !$request->user()->is_admin) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
                if (!$request->is('/', 'contact', 'services', 'pricing', 'portfolio', 'portfolio/*', 'portal', 'admin/login')) {
                    return $request->isMethod('GET') ? redirect('/portal') : response('Customer access is temporarily unavailable.', 403);
                }
            }
            if ($request->is('signup','login','forgot-password','reset-password','reset-password/*','email/*','security','security/*')) {
                return $request->isMethod('GET') ? redirect('/portal') : response('Customer access is temporarily unavailable.', 403);
            }
        }

        if ($request->user()?->is_active === false) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect('/login')->withErrors(['email' => 'Please contact us about access to your account.']);
        }

        if (!$request->is('logout', 'security', 'security/*', 'email/verify/*', 'email/verification-notification')
            && \App\Services\CustomerSecurity::pending($request)) {
            if ($request->header('X-Inertia')) {
                return \Inertia\Inertia::location('/security');
            }
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Complete account verification.'], 403);
            }
            return redirect('/security');
        }

        return $next($request);
    }
}

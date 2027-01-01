<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $actor = $request->user();
        if (!$actor && $request->isMethod('GET') && !$request->expectsJson()) {
            return redirect()->guest((\App\Services\CustomerSecurity::accessMode() === 'inquiry') ? '/admin/login' : '/login');
        }
        abort_unless($actor?->is_admin && $actor->is_active, 403);

        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}

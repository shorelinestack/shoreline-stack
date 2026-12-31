<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class DraftAccess
{
    public function handle(Request $request, Closure $next)
    {
        $request->headers->set('Accept', 'application/json');
        $expected = config('services.invoice_drafts.token_hash');
        $token = $request->bearerToken();
        if (!$token || !$expected || !hash_equals($expected, hash('sha256', $token))) {
            return response()->json(['message'=>'Draft API access required.'],401);
        }
        if (!$request->isMethod('GET') && !$request->isJson()) {
            return response()->json(['message'=>'Send a JSON object.'],415);
        }
        $response = $next($request);
        $response->headers->set('Cache-Control','private, no-store');
        return $response;
    }
}

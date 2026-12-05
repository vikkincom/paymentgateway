<?php

namespace App\Http;

use Closure;
use Illuminate\Http\Request;

final class AdminOnly
{
    public function handle(Request $request, Closure $next)
    {
        if (!$request->user()) {
            return $request->expectsJson() ? response()->json(['message' => 'Sign in required.'], 401) : redirect('/admin/login');
        }
        abort_unless($request->user()->is_admin, 403);
        return $next($request);
    }
}

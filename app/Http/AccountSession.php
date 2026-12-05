<?php

namespace App\Http;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class AccountSession
{
    public function handle(Request $r, Closure $next)
    {
        $u = $r->user();
        if ($u && ($u->disabled_at || (int)$u->access_version !== (int)$r->session()->get('access_version',0))) {
            Auth::logout();
            $r->session()->invalidate();
            $r->session()->regenerateToken();
            if (!$r->is('pay/*','i/*','docs','docs/*','login','admin/login','register')) {
                return $r->expectsJson() ? response()->json(['message' => 'Please sign in again.'],401)
                    : redirect($r->is('admin','admin/*') ? '/admin/login' : '/login');
            }
        }
        return $next($r);
    }
}

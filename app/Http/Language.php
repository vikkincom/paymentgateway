<?php

namespace App\Http;

use Closure;
use Illuminate\Http\Request;

final class Language
{
    public function handle(Request $request,Closure $next)
    {
        $codes=['en'=>'en','pt-BR'=>'pt_BR','hi'=>'hi'];
        $choice=$request->cookie('rillpay_locale') ?: $request->getPreferredLanguage(array_keys($codes));
        app()->setLocale($codes[$choice] ?? 'en');
        return $next($request);
    }
}

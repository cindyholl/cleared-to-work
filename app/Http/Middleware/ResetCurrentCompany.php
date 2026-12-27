<?php

namespace App\Http\Middleware;

use App\Support\CurrentCompany;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResetCurrentCompany
{
    public function handle(Request $request, Closure $next): Response
    {
        app(CurrentCompany::class)->set(null);

        return $next($request);
    }
}

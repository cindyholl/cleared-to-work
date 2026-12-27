<?php

namespace App\Http\Middleware;

use App\Models\Company;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RedirectCompanyHost
{
    public function handle(Request $request, Closure $next): Response
    {
        $company = $this->companyFromHost($request);

        if ($company === null) {
            return $next($request);
        }

        if (! $request->is('/') && ! $request->is('dashboard')) {
            return $next($request);
        }

        if ($request->user() === null) {
            return redirect()->guest(route('companies.show', $company));
        }

        return redirect()->route('companies.show', $company);
    }

    private function companyFromHost(Request $request): ?Company
    {
        $host = strtolower($request->getHost());
        $suffix = '.clearedtowork.ca';

        if (! str_ends_with($host, $suffix)) {
            return null;
        }

        $subdomain = substr($host, 0, -strlen($suffix));

        if ($subdomain === '' || str_contains($subdomain, '.') || in_array($subdomain, ['www', 'mail'], true)) {
            return null;
        }

        return Company::query()->where('subdomain', $subdomain)->first();
    }
}

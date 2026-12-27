<?php

namespace App\Http\Middleware;

use App\Models\Company;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RedirectPublicHost
{
    public function handle(Request $request, Closure $next): Response
    {
        $host = strtolower($request->getHost());

        if (! $this->isLiveHost($host)) {
            return $next($request);
        }

        if ($this->isKnownCompanyHost($host)) {
            if (! $request->secure()) {
                return redirect()->away('https://'.$host.$request->getRequestUri(), 301);
            }

            return $next($request);
        }

        $unknownCompanyHost = $this->isUnknownCompanyHost($host);
        $needsCanonicalHost = $host !== 'clearedtowork.ca' || $unknownCompanyHost;

        if (! $request->secure() || $needsCanonicalHost) {
            $path = $unknownCompanyHost ? '/' : $request->getRequestUri();

            return redirect()->away('https://clearedtowork.ca'.$path, 301);
        }

        return $next($request);
    }

    private function isLiveHost(string $host): bool
    {
        return $host === 'clearedtowork.ca'
            || $host === 'www.clearedtowork.ca'
            || str_ends_with($host, '.clearedtowork.ca');
    }

    private function isKnownCompanyHost(string $host): bool
    {
        $subdomain = $this->subdomain($host);

        return $subdomain !== null
            && Company::query()->where('subdomain', $subdomain)->exists();
    }

    private function isUnknownCompanyHost(string $host): bool
    {
        return $this->subdomain($host) !== null && ! $this->isKnownCompanyHost($host);
    }

    private function subdomain(string $host): ?string
    {
        if (! str_ends_with($host, '.clearedtowork.ca')) {
            return null;
        }

        $subdomain = substr($host, 0, -strlen('.clearedtowork.ca'));

        if ($subdomain === '' || str_contains($subdomain, '.') || in_array($subdomain, ['www', 'mail'], true)) {
            return null;
        }

        return $subdomain;
    }
}

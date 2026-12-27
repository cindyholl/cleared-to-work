<?php

namespace App\Support;

use App\Models\Visit;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class VisitRecorder
{
    public function record(Request $request): void
    {
        if (! $this->shouldRecord($request)) {
            return;
        }

        Visit::query()->create([
            'path' => $this->path($request),
            'device' => $this->device($request),
            'referrer' => $this->referrer($request),
            'visited_at' => now(),
        ]);
    }

    public function shouldRecord(Request $request): bool
    {
        if (! $request->isMethod('GET') || $request->prefetch()) {
            return false;
        }

        if ($request->ajax() && ! $request->inertia()) {
            return false;
        }

        if ($request->user() !== null) {
            return false;
        }

        if ($this->isBot($request->userAgent() ?? '')) {
            return false;
        }

        return in_array($this->path($request), ['/', '/login'], true);
    }

    public function path(Request $request): string
    {
        $path = '/'.ltrim($request->path(), '/');

        return $path === '//' ? '/' : $path;
    }

    public function device(Request $request): string
    {
        $agent = Str::lower($request->userAgent() ?? '');

        if (Str::contains($agent, ['iphone', 'ipod', 'android', 'mobile', 'windows phone'])) {
            return 'phone';
        }

        return 'computer';
    }

    public function referrer(Request $request): ?string
    {
        $referrer = $request->headers->get('referer');

        if (! is_string($referrer) || $referrer === '') {
            return null;
        }

        $host = parse_url($referrer, PHP_URL_HOST);

        if (! is_string($host) || $host === '' || $host === $request->getHost()) {
            return null;
        }

        return Str::limit($host, 180, '');
    }

    private function isBot(string $agent): bool
    {
        return Str::contains(Str::lower($agent), [
            'bot',
            'crawl',
            'spider',
            'slurp',
            'facebookexternalhit',
        ]);
    }
}

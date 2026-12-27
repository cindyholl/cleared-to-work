<?php

namespace App\Http\Controllers;

use App\Models\Visit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        if (! $user?->isPlatformOwner()) {
            return redirect()->to($user?->homePath() ?? route('login'));
        }

        $since = Carbon::now()->subDays(6)->startOfDay();

        $recent = Visit::query()->where('visited_at', '>=', $since);

        return Inertia::render('dashboard', [
            'totals' => [
                'all' => Visit::query()->count(),
                'today' => Visit::query()->where('visited_at', '>=', Carbon::now()->startOfDay())->count(),
                'week' => (clone $recent)->count(),
            ],
            'pages' => Visit::query()
                ->selectRaw('path, count(*) as visits')
                ->groupBy('path')
                ->orderByDesc('visits')
                ->get(),
            'devices' => [
                'phone' => Visit::query()->where('device', 'phone')->count(),
                'computer' => Visit::query()->where('device', 'computer')->count(),
            ],
            'referrers' => Visit::query()
                ->selectRaw('referrer, count(*) as visits')
                ->groupBy('referrer')
                ->orderByDesc('visits')
                ->get()
                ->map(fn (Visit $visit) => [
                    'source' => $visit->referrer ?: 'Direct or unknown',
                    'visits' => (int) $visit->visits,
                ]),
        ]);
    }
}

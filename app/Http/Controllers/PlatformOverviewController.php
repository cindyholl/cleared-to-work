<?php

namespace App\Http\Controllers;

use App\Support\PlatformOverview;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PlatformOverviewController extends Controller
{
    public function show(Request $request): Response
    {
        abort_unless($request->user()?->isPlatformOwner(), 404);

        return Inertia::render('overview', PlatformOverview::forPlatform());
    }

    public function download(Request $request): StreamedResponse
    {
        abort_unless($request->user()?->isPlatformOwner(), 404);

        return response()->streamDownload(function (): void {
            $handle = fopen('php://output', 'w');
            abort_unless($handle !== false, 500);
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['Metric', 'Value']);

            foreach (PlatformOverview::marketingRows() as $row) {
                fputcsv($handle, $row);
            }

            fclose($handle);
        }, 'clearedtowork-training-totals.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}

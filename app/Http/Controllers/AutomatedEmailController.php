<?php

namespace App\Http\Controllers;

use App\Support\AutomatedEmails;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

class AutomatedEmailController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()?->isPlatformOwner(), 404);

        return Inertia::render('automated-emails', [
            'emails' => AutomatedEmails::catalog(),
            'sends' => AutomatedEmails::recent(),
        ]);
    }

    public function template(Request $request, string $kind): HttpResponse
    {
        abort_unless($request->user()?->isPlatformOwner(), 404);

        $template = AutomatedEmails::template($kind);
        abort_unless($template !== null, 404);

        if ($template['type'] === 'html') {
            return response($template['body'], 200, [
                'Content-Type' => 'text/html; charset=UTF-8',
            ]);
        }

        return response($template['body'], 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    }
}

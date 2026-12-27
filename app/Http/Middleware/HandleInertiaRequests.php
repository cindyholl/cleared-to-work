<?php

namespace App\Http\Middleware;

use App\Support\BrandColour;
use App\Support\CurrentCompany;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
                'isPlatformOwner' => (bool) $request->user()?->isPlatformOwner(),
                'companies' => $request->user()
                    ? $request->user()->accessibleCompanies()->map(fn ($company) => [
                        'name' => $company->name,
                        'subdomain' => $company->subdomain,
                    ])->values()
                    : [],
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'branding' => $this->branding(),
            'currentCompany' => $this->currentCompany($request),
            'flash' => [
                'enquirySent' => (bool) $request->session()->get('enquirySent'),
                'invitationSent' => (bool) $request->session()->get('invitationSent'),
                'brandingWarning' => $request->session()->get('brandingWarning'),
                'billingNotice' => $request->session()->get('billingNotice'),
                'personNotice' => $request->session()->get('personNotice'),
            ],
        ];
    }

    /**
     * @return array{name: string, logoUrl: string|null, colour: string|null, foreground: string|null}|null
     */
    private function branding(): ?array
    {
        $company = app(CurrentCompany::class)->get();

        if ($company === null) {
            return null;
        }

        return [
            'name' => $company->name,
            'logoUrl' => $company->logo ? route('companies.logo', $company) : null,
            'colour' => $company->colour,
            'foreground' => $company->colour ? BrandColour::foreground($company->colour) : null,
        ];
    }

    /**
     * @return array{name: string, subdomain: string, canManageTraining: bool}|null
     */
    private function currentCompany(Request $request): ?array
    {
        $company = app(CurrentCompany::class)->get();
        $user = $request->user();

        if ($company === null || $user === null) {
            return null;
        }

        return [
            'name' => $company->name,
            'subdomain' => $company->subdomain,
            'canManageTraining' => $user->can('manageTraining', $company),
        ];
    }
}

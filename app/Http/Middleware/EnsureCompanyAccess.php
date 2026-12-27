<?php

namespace App\Http\Middleware;

use App\Models\Company;
use App\Support\CompanyBilling;
use App\Support\CurrentCompany;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCompanyAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $company = $this->companyFromRoute($request);

        if ($company === null) {
            abort(404);
        }

        $user = $request->user();

        if ($user === null || ! $user->belongsToCompany($company)) {
            abort(404);
        }

        $request->route()?->setParameter('company', $company);
        app(CurrentCompany::class)->set($company);
        CompanyBilling::syncTrial($company);

        return $next($request);
    }

    private function companyFromRoute(Request $request): ?Company
    {
        $company = $request->route('company');

        if ($company instanceof Company) {
            return $company;
        }

        if (! is_string($company) || $company === '') {
            return null;
        }

        return Company::query()->where('subdomain', $company)->first();
    }
}

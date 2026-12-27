<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCompanySignupRequest;
use App\Mail\CompanySignedUp;
use App\Models\Company;
use App\Models\Membership;
use App\Models\User;
use App\Support\PublicPageSeo;
use App\Support\StarterPathSync;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class CompanySignupController extends Controller
{
    public function create(Request $request): Response
    {
        return Inertia::render('auth/company-signup', [
            'email' => (string) $request->query('email', ''),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ])->withViewData(PublicPageSeo::signup());
    }

    public function store(StoreCompanySignupRequest $request): RedirectResponse
    {
        [$company, $admin] = DB::transaction(function () use ($request) {
            $user = User::query()->create([
                'name' => $request->validated('name'),
                'email' => $request->validated('email'),
                'password' => $request->validated('password'),
            ]);

            $user->forceFill([
                'email_verified_at' => now(),
                'is_platform_owner' => false,
            ])->save();

            $company = Company::query()->create([
                'name' => $request->validated('company'),
                'subdomain' => $request->validated('subdomain'),
                'contact_email' => $user->email,
                'status' => 'active',
                'plan' => Company::PLAN_STANDARD,
                'billing_status' => Company::BILLING_TRIAL,
                'trial_ends_at' => now()->addDays(Company::TRIAL_DAYS),
                'paid_seats' => 0,
            ]);

            Membership::query()->withoutGlobalScopes()->create([
                'company_id' => $company->id,
                'user_id' => $user->id,
                'role' => Membership::ROLE_ADMIN,
                'is_active' => true,
            ]);

            StarterPathSync::copyToNewCompany($company);

            Auth::login($user);
            $request->session()->regenerate();

            return [$company, $user];
        });

        try {
            Mail::to(config('mail.enquiry_to'))->send(
                new CompanySignedUp($company, $admin),
            );
        } catch (\Throwable $exception) {
            report($exception);
        }

        return redirect()->route('companies.show', $company);
    }
}

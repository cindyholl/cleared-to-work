<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateCompanyBrandingRequest;
use App\Http\Requests\UpdateCompanyContactRequest;
use App\Http\Requests\UpdateCompanyPolicyDetailsRequest;
use App\Http\Requests\UpdateCompanyWorkplaceRequest;
use App\Models\Company;
use App\Support\BrandColour;
use App\Support\CompanyContact;
use App\Support\ModuleCongrats;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BrandingController extends Controller
{
    public function edit(Request $request, Company $company): Response
    {
        abort_unless($request->user()?->can('manageTraining', $company), 404);

        return Inertia::render('companies/branding', [
            'company' => [
                'name' => $company->name,
                'subdomain' => $company->subdomain,
                'logo_url' => $company->logo ? route('companies.logo', $company) : null,
                'colour' => $company->colour,
                'contact_role' => $company->contact_role ?: CompanyContact::ROLE_SUPERVISOR,
                'contact_name' => $company->contact_name,
                'contact_phone' => $company->contact_phone,
                'sds_location' => $company->sds_location,
                'eyewash_location' => $company->eyewash_location,
                'owner_name' => $company->owner_name,
                'owner_phone' => $company->owner_phone,
                'safety_rep' => $company->safety_rep,
                'first_aid' => $company->first_aid,
                'policy_date' => $company->policy_date?->toDateString(),
                'policy_records_email' => $company->policy_records_email,
                'contact_matches_owner' => ModuleCongrats::contactMatchesOwner($company),
            ],
        ]);
    }

    public function updateContact(UpdateCompanyContactRequest $request, Company $company): RedirectResponse
    {
        $company->forceFill($request->safe()->only([
            'contact_role',
            'contact_name',
            'contact_phone',
        ]))->save();

        ModuleCongrats::releaseHeld($company);

        return redirect()->route('companies.branding.edit', $company);
    }

    public function updateWorkplace(UpdateCompanyWorkplaceRequest $request, Company $company): RedirectResponse
    {
        $company->forceFill($request->safe()->only([
            'sds_location',
            'eyewash_location',
        ]))->save();

        ModuleCongrats::releaseHeld($company);

        return redirect()->route('companies.branding.edit', $company);
    }

    public function updatePolicyDetails(UpdateCompanyPolicyDetailsRequest $request, Company $company): RedirectResponse
    {
        $details = $request->safe()->only([
            'owner_name',
            'safety_rep',
            'first_aid',
            'policy_date',
        ]);

        if ($request->exists('owner_phone')) {
            $phone = $request->validated('owner_phone');
            $details['owner_phone'] = is_string($phone) && $phone !== '' ? $phone : null;
        }

        if ($request->exists('policy_records_email')) {
            $email = $request->validated('policy_records_email');
            $details['policy_records_email'] = is_string($email) && $email !== '' ? $email : null;
        }

        $company->forceFill($details)->save();

        ModuleCongrats::releaseHeld($company);

        return redirect()->back();
    }

    public function update(UpdateCompanyBrandingRequest $request, Company $company): RedirectResponse
    {
        $warning = null;

        if ($request->filled('colour')) {
            $visible = BrandColour::visibleOnWhite($request->validated('colour'));
            $company->colour = $visible['colour'];

            if ($visible['darkened']) {
                $warning = 'That colour is too pale to see on white. A darker shade was saved.';
            }
        }

        if ($request->hasFile('logo')) {
            $file = $request->file('logo');
            $extension = $file->guessExtension() ?: $file->getClientOriginalExtension();
            $diskPath = $file->storeAs(
                'logos/'.$company->id,
                Str::uuid()->toString().'.'.$extension,
                'local',
            );

            if (is_string($company->logo) && $company->logo !== '') {
                Storage::disk('local')->delete($company->logo);
            }

            $company->logo = $diskPath;
        }

        $company->save();

        $redirect = redirect()->route('companies.branding.edit', $company);

        if ($warning !== null) {
            return $redirect->with('brandingWarning', $warning);
        }

        return $redirect;
    }

    public function logo(Request $request, Company $company): StreamedResponse
    {
        abort_unless($request->user()?->belongsToCompany($company), 404);
        abort_unless(is_string($company->logo) && $company->logo !== '', 404);
        abort_unless(Storage::disk('local')->exists($company->logo), 404);

        return Storage::disk('local')->response($company->logo);
    }
}

<?php

namespace App\Http\Controllers;

use App\Http\Requests\AgreeToTextsRequest;
use App\Http\Requests\StopTextsRequest;
use App\Models\Company;
use App\Models\TextConsent;
use App\Support\MobileNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TextsController extends Controller
{
    public function show(Request $request, Company $company): Response
    {
        $user = $request->user();
        $membership = $user?->membershipFor($company);
        abort_unless($membership !== null, 404);
        abort_unless($user?->can('manageTraining', $company) === true, 404);

        $consent = TextConsent::query()
            ->where('user_id', $user?->id)
            ->first();

        return Inertia::render('companies/texts', [
            'company' => [
                'name' => $company->name,
                'subdomain' => $company->subdomain,
            ],
            'mobile' => $membership->mobile,
            'agreed' => (bool) $consent?->allowsTexts(),
            'stopped' => $consent?->stopped_at !== null,
        ]);
    }

    public function agree(AgreeToTextsRequest $request, Company $company): RedirectResponse
    {
        $user = $request->user();
        $membership = $user->membershipFor($company);
        abort_unless($membership !== null, 404);
        abort_unless($user->can('manageTraining', $company), 404);

        $membership->forceFill([
            'mobile' => MobileNumber::normalize($request->validated('mobile')),
        ])->save();

        TextConsent::query()->updateOrCreate(
            [
                'company_id' => $company->id,
                'user_id' => $user->id,
            ],
            [
                'agreed_at' => now(),
                'stopped_at' => null,
            ],
        );

        return back();
    }

    public function stop(StopTextsRequest $request, Company $company): RedirectResponse
    {
        abort_unless($request->user()?->membershipFor($company) !== null, 404);
        abort_unless($request->user()?->can('manageTraining', $company) === true, 404);

        $consent = TextConsent::query()->firstOrCreate(
            [
                'company_id' => $company->id,
                'user_id' => $request->user()->id,
            ],
            [
                'agreed_at' => null,
                'stopped_at' => now(),
            ],
        );

        if ($consent->stopped_at === null) {
            $consent->forceFill(['stopped_at' => now()])->save();
        }

        return back();
    }
}

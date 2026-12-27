<?php

namespace App\Http\Controllers;

use App\Http\Requests\CorrectPersonEmailRequest;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Membership;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class EmailLogController extends Controller
{
    public function index(Request $request, Company $company): Response
    {
        abort_unless($request->user()?->can('manageTraining', $company), 404);

        return Inertia::render('companies/email-log', [
            'company' => [
                'name' => $company->name,
                'subdomain' => $company->subdomain,
            ],
            'corrections' => AuditLog::query()
                ->with(['user:id,name', 'changer:id,name'])
                ->where('action', AuditLog::ACTION_EMAIL_CORRECTED)
                ->orderByDesc('id')
                ->get()
                ->map(fn (AuditLog $log) => [
                    'id' => $log->id,
                    'name' => $log->user->name,
                    'old_email' => $log->old_email,
                    'new_email' => $log->new_email,
                    'changed_by' => $log->changer->name,
                    'changed_at' => $log->created_at?->timezone(config('app.timezone'))->format('j M Y H:i'),
                ]),
        ]);
    }

    public function update(CorrectPersonEmailRequest $request, Company $company, Membership $membership): RedirectResponse
    {
        abort_unless($membership->company_id === $company->id, 404);

        $membership->load('user');
        $person = $membership->user;
        $oldEmail = $person->email;
        $newEmail = $request->validated('email');

        DB::transaction(function () use ($request, $person, $oldEmail, $newEmail): void {
            $person->forceFill(['email' => $newEmail])->save();

            $companyIds = Membership::query()
                ->withoutGlobalScopes()
                ->where('user_id', $person->id)
                ->pluck('company_id');

            foreach ($companyIds as $companyId) {
                AuditLog::query()->withoutGlobalScopes()->create([
                    'company_id' => $companyId,
                    'user_id' => $person->id,
                    'changed_by' => $request->user()->id,
                    'action' => AuditLog::ACTION_EMAIL_CORRECTED,
                    'old_email' => $oldEmail,
                    'new_email' => $newEmail,
                ]);
            }
        });

        return back();
    }
}

<?php

namespace App\Http\Controllers;

use App\Http\Requests\ManagePersonRequest;
use App\Http\Requests\SetPersonPasswordRequest;
use App\Http\Requests\UpdatePersonRequest;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Membership;
use App\Support\PersonRecords;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;

class PersonAdminController extends Controller
{
    public function update(UpdatePersonRequest $request, Company $company, Membership $membership): RedirectResponse
    {
        abort_unless($membership->company_id === $company->id, 404);

        $membership->load('user');
        $person = $membership->user;
        $oldName = $person->name;
        $oldMobile = $membership->mobile;
        $name = (string) $request->validated('name');
        $mobile = $request->validated('mobile');

        DB::transaction(function () use ($request, $company, $membership, $person, $oldName, $oldMobile, $name, $mobile): void {
            $person->forceFill(['name' => $name])->save();
            $membership->forceFill(['mobile' => $mobile])->save();

            AuditLog::query()->create([
                'company_id' => $company->id,
                'user_id' => $person->id,
                'changed_by' => $request->user()->id,
                'action' => AuditLog::ACTION_PERSON_UPDATED,
                'old_email' => $person->email,
                'new_email' => $person->email,
                'details' => 'Updated '.$oldName.' to '.$name.'. Mobile changed from '.($oldMobile ?: 'not set').' to '.($mobile ?: 'not set').'.',
            ]);
        });

        return back()->with('personNotice', 'Person saved.');
    }

    public function setPassword(SetPersonPasswordRequest $request, Company $company, Membership $membership): RedirectResponse
    {
        abort_unless($membership->company_id === $company->id, 404);

        $membership->load('user');
        $person = $membership->user;

        $person->forceFill([
            'password' => $request->validated('password'),
        ])->save();

        AuditLog::query()->create([
            'company_id' => $company->id,
            'user_id' => $person->id,
            'changed_by' => $request->user()->id,
            'action' => AuditLog::ACTION_PASSWORD_SET,
            'old_email' => $person->email,
            'new_email' => $person->email,
            'details' => 'Set a new password for '.$person->name.'.',
        ]);

        return back()->with('personNotice', 'Password saved. Tell this person the new password yourself. It is not sent by email.');
    }

    public function sendPasswordReset(ManagePersonRequest $request, Company $company, Membership $membership): RedirectResponse
    {
        abort_unless($membership->company_id === $company->id, 404);

        $membership->load('user');
        $person = $membership->user;

        $status = Password::sendResetLink(['email' => $person->email]);

        if ($status !== Password::RESET_LINK_SENT) {
            return back()->with('personNotice', 'The password reset email could not be sent.');
        }

        AuditLog::query()->create([
            'company_id' => $company->id,
            'user_id' => $person->id,
            'changed_by' => $request->user()->id,
            'action' => AuditLog::ACTION_PASSWORD_RESET_SENT,
            'old_email' => $person->email,
            'new_email' => $person->email,
            'details' => 'Sent a password reset email to '.$person->email.'.',
        ]);

        return back()->with('personNotice', 'Password reset email sent to '.$person->email.'.');
    }

    public function archive(ManagePersonRequest $request, Company $company, Membership $membership): RedirectResponse
    {
        abort_unless($membership->company_id === $company->id, 404);

        $membership->load('user');
        $membership->forceFill(['is_active' => false])->save();

        AuditLog::query()->create([
            'company_id' => $company->id,
            'user_id' => $membership->user_id,
            'changed_by' => $request->user()->id,
            'action' => AuditLog::ACTION_PERSON_ARCHIVED,
            'old_email' => $membership->user->email,
            'new_email' => $membership->user->email,
            'details' => 'Archived '.$membership->user->name.'. Training records stay with the company.',
        ]);

        return redirect()
            ->route('companies.people.index', $company)
            ->with('personNotice', $membership->user->name.' is archived. Their training records stay with '.$company->name.'.');
    }

    public function restore(ManagePersonRequest $request, Company $company, Membership $membership): RedirectResponse
    {
        abort_unless($membership->company_id === $company->id, 404);

        $membership->load('user');
        $membership->forceFill(['is_active' => true])->save();

        AuditLog::query()->create([
            'company_id' => $company->id,
            'user_id' => $membership->user_id,
            'changed_by' => $request->user()->id,
            'action' => AuditLog::ACTION_PERSON_RESTORED,
            'old_email' => $membership->user->email,
            'new_email' => $membership->user->email,
            'details' => 'Restored '.$membership->user->name.'.',
        ]);

        return back()->with('personNotice', $membership->user->name.' is active again.');
    }

    public function remove(ManagePersonRequest $request, Company $company, Membership $membership): RedirectResponse
    {
        abort_unless($membership->company_id === $company->id, 404);

        $membership->load('user');
        $person = $membership->user;

        if (PersonRecords::exist($membership)) {
            return back()->with('personNotice', 'This person has training records. Archive them so the records stay with '.$company->name.'.');
        }

        DB::transaction(function () use ($request, $company, $membership, $person): void {
            AuditLog::query()->create([
                'company_id' => $company->id,
                'user_id' => $person->id,
                'changed_by' => $request->user()->id,
                'action' => AuditLog::ACTION_PERSON_REMOVED,
                'old_email' => $person->email,
                'new_email' => $person->email,
                'details' => 'Removed '.$person->name.' from '.$company->name.'.',
            ]);

            $membership->delete();
        });

        return redirect()
            ->route('companies.people.index', $company)
            ->with('personNotice', $person->name.' was removed from '.$company->name.'.');
    }
}

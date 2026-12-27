<?php

namespace App\Http\Controllers;

use App\Http\Requests\AcceptInvitationRequest;
use App\Http\Requests\StoreInvitationRequest;
use App\Mail\InvitationMail;
use App\Models\Assignment;
use App\Models\Company;
use App\Models\Invitation;
use App\Models\LearningPath;
use App\Models\Membership;
use App\Models\User;
use App\Support\CurrentCompany;
use App\Support\TrainingMessenger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class InvitationController extends Controller
{
    public function store(StoreInvitationRequest $request, Company $company): RedirectResponse
    {
        $plainToken = Str::random(64);

        $invitation = Invitation::query()->updateOrCreate(
            [
                'company_id' => $company->id,
                'email' => strtolower($request->validated('email')),
                'accepted_at' => null,
            ],
            [
                'invited_by' => $request->user()->id,
                'name' => $request->validated('name'),
                'role' => $request->validated('role'),
                'learning_path_id' => $request->validated('learning_path_id'),
                'token_hash' => Invitation::hashToken($plainToken),
                'expires_at' => now()->addDays(7),
            ],
        );

        $invitation->load('company');

        Mail::to($invitation->email)->send(new InvitationMail(
            $invitation,
            route('invitations.show', $plainToken),
        ));

        return back()->with('invitationSent', true);
    }

    public function show(Request $request, string $token): Response
    {
        $invitation = Invitation::findByPlainToken($token);

        if ($invitation === null || ! $invitation->isPending()) {
            return Inertia::render('auth/invitation-unavailable', [
                'reason' => $invitation?->accepted_at ? 'used' : 'expired',
            ]);
        }

        $invitation->load('company');
        $existing = User::query()->where('email', $invitation->email)->first();
        $signedInUser = $request->user();

        return Inertia::render('auth/accept-invitation', [
            'token' => $token,
            'email' => $invitation->email,
            'name' => $invitation->name,
            'company' => $invitation->company->name,
            'role' => $invitation->role,
            'existingAccount' => $existing !== null,
            'signedInAsInvitee' => $signedInUser?->email === $invitation->email,
            'signedInAsSomeoneElse' => $signedInUser !== null && $signedInUser->email !== $invitation->email,
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    public function accept(AcceptInvitationRequest $request, string $token, TrainingMessenger $messenger): RedirectResponse
    {
        $invitation = Invitation::findByPlainToken($token);

        abort_unless($invitation !== null && $invitation->isPending(), 404);

        $invitation->load('company');
        $existing = User::query()->where('email', $invitation->email)->first();

        if ($existing !== null) {
            $user = $request->user();

            if ($user === null || $user->email !== $invitation->email) {
                return redirect()
                    ->guest(route('login'))
                    ->with('status', 'Log in with '.$invitation->email.' to join '.$invitation->company->name.'.');
            }
        } else {
            $user = null;
        }

        $assignment = null;

        $user = DB::transaction(function () use ($request, $invitation, $existing, $user, &$assignment) {
            if ($existing === null) {
                $user = User::query()->create([
                    'name' => $request->validated('name'),
                    'email' => $invitation->email,
                    'password' => $request->validated('password'),
                ]);
                $user->forceFill([
                    'email_verified_at' => now(),
                    'is_platform_owner' => false,
                ])->save();
            }

            $membershipData = [
                'role' => $invitation->role,
                'is_active' => true,
            ];

            if ($existing === null) {
                $membershipData['mobile'] = $request->validated('mobile');
            }

            Membership::query()->withoutGlobalScopes()->updateOrCreate(
                [
                    'company_id' => $invitation->company_id,
                    'user_id' => $user->id,
                ],
                $membershipData,
            );

            $assignment = $this->assignInvitedPath($invitation, $user);

            $invitation->forceFill(['accepted_at' => now()])->save();

            return $user;
        });

        if ($assignment?->wasRecentlyCreated) {
            $messenger->sendAssigned($assignment);
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->to($user->homePath());
    }

    private function assignInvitedPath(Invitation $invitation, User $user): ?Assignment
    {
        if ($invitation->learning_path_id === null) {
            return null;
        }

        app(CurrentCompany::class)->set($invitation->company);

        $path = LearningPath::query()
            ->where('company_id', $invitation->company_id)
            ->whereKey($invitation->learning_path_id)
            ->first();

        if ($path === null || ! $path->pathLessons()->whereNotNull('lesson_id')->exists()) {
            return null;
        }

        $dueDate = $path->deadline_days !== null
            ? now()->addDays($path->deadline_days)->toDateString()
            : null;

        return Assignment::query()->firstOrCreate(
            [
                'learning_path_id' => $path->id,
                'user_id' => $user->id,
                'repeat_number' => 1,
            ],
            [
                'company_id' => $invitation->company_id,
                'assigned_by' => $invitation->invited_by,
                'due_date' => $dueDate,
            ],
        );
    }
}

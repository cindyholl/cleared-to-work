<?php

namespace Tests\Feature;

use App\Mail\InvitationMail;
use App\Mail\PathAssignedMail;
use App\Models\Assignment;
use App\Models\Company;
use App\Models\Invitation;
use App\Models\LearningPath;
use App\Models\LearningPathLesson;
use App\Models\Lesson;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class InvitationTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_admin_can_invite_an_employee_and_the_person_can_join(): void
    {
        Mail::fake();

        [$abate, $harbour, $abateAdmin] = $this->twoCompanies();

        $this->actingAs($abateAdmin)
            ->from(route('companies.show', $abate))
            ->post(route('companies.invitations.store', $abate), [
                'name' => 'New Hire',
                'email' => 'new-hire@example.com',
                'role' => Membership::ROLE_EMPLOYEE,
            ])
            ->assertRedirect(route('companies.show', $abate))
            ->assertSessionHas('invitationSent', true);

        $this->assertDatabaseHas('invitations', [
            'company_id' => $abate->id,
            'email' => 'new-hire@example.com',
            'role' => Membership::ROLE_EMPLOYEE,
            'accepted_at' => null,
        ]);
        $this->assertDatabaseMissing('users', ['email' => 'new-hire@example.com']);

        $token = $this->tokenFromMail();

        $this->assertDatabaseMissing('invitations', ['token_hash' => $token]);

        auth()->logout();

        $this->get(route('invitations.show', $token))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/accept-invitation')
                ->where('email', 'new-hire@example.com')
                ->where('company', 'Abate and Associates')
                ->where('existingAccount', false));

        $this->post(route('invitations.accept', $token), [
            'name' => 'New Hire',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertRedirect(route('companies.show', $abate, absolute: false));

        $user = User::query()->where('email', 'new-hire@example.com')->first();

        $this->assertNotNull($user);
        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->belongsToCompany($abate));
        $this->assertFalse($user->belongsToCompany($harbour));
        $this->assertNotNull($user->email_verified_at);

        $this->get(route('companies.show', $harbour))->assertNotFound();
        $this->get(route('invitations.show', $token))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/invitation-unavailable')
                ->where('reason', 'used'));
    }

    public function test_platform_owner_can_invite_a_company_admin(): void
    {
        Mail::fake();

        [$abate] = $this->twoCompanies();
        $owner = User::factory()->platformOwner()->create();

        $this->actingAs($owner)
            ->post(route('companies.invitations.store', $abate), [
                'name' => 'Second Admin',
                'email' => 'second-admin@example.com',
                'role' => Membership::ROLE_ADMIN,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('invitations', [
            'company_id' => $abate->id,
            'email' => 'second-admin@example.com',
            'role' => Membership::ROLE_ADMIN,
        ]);
    }

    public function test_company_admin_cannot_invite_someone_to_another_company(): void
    {
        Mail::fake();

        [, $harbour, $abateAdmin] = $this->twoCompanies();

        $this->actingAs($abateAdmin)
            ->post(route('companies.invitations.store', $harbour), [
                'name' => 'Wrong Company',
                'email' => 'wrong@example.com',
                'role' => Membership::ROLE_EMPLOYEE,
            ])
            ->assertNotFound();

        $this->assertDatabaseMissing('invitations', ['email' => 'wrong@example.com']);
        Mail::assertNothingSent();
    }

    public function test_employee_cannot_invite_people(): void
    {
        Mail::fake();

        [$abate] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();

        $this->actingAs($employee)
            ->post(route('companies.invitations.store', $abate), [
                'name' => 'Blocked',
                'email' => 'blocked@example.com',
                'role' => Membership::ROLE_EMPLOYEE,
            ])
            ->assertForbidden();

        Mail::assertNothingSent();
    }

    public function test_company_admin_cannot_invite_another_admin(): void
    {
        Mail::fake();

        [$abate, , $abateAdmin] = $this->twoCompanies();

        $this->actingAs($abateAdmin)
            ->from(route('companies.show', $abate))
            ->post(route('companies.invitations.store', $abate), [
                'name' => 'Nope',
                'email' => 'nope@example.com',
                'role' => Membership::ROLE_ADMIN,
            ])
            ->assertRedirect(route('companies.show', $abate))
            ->assertSessionHasErrors('role');

        Mail::assertNothingSent();
    }

    public function test_expired_invitation_cannot_be_used(): void
    {
        [$abate] = $this->twoCompanies();
        $token = 'expired-token-value-1234567890';

        Invitation::factory()->expired()->create([
            'company_id' => $abate->id,
            'invited_by' => User::query()->where('email', 'abate-admin@example.com')->value('id'),
            'email' => 'late@example.com',
            'token_hash' => Invitation::hashToken($token),
        ]);

        $this->get(route('invitations.show', $token))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/invitation-unavailable')
                ->where('reason', 'expired'));

        $this->post(route('invitations.accept', $token), [
            'name' => 'Late Person',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertNotFound();

        $this->assertDatabaseMissing('users', ['email' => 'late@example.com']);
    }

    public function test_existing_user_can_join_a_second_company_from_an_invitation(): void
    {
        Mail::fake();

        [$abate, $harbour, $abateAdmin] = $this->twoCompanies();
        $harbourEmployee = User::query()->where('email', 'harbour-employee@example.com')->firstOrFail();

        $this->actingAs($abateAdmin)
            ->post(route('companies.invitations.store', $abate), [
                'name' => 'Harbour Employee',
                'email' => 'harbour-employee@example.com',
                'role' => Membership::ROLE_EMPLOYEE,
            ])
            ->assertRedirect();

        $token = $this->tokenFromMail();

        auth()->logout();

        $this->actingAs($harbourEmployee)
            ->post(route('invitations.accept', $token))
            ->assertRedirect();

        $this->assertTrue($harbourEmployee->fresh()->belongsToCompany($abate));
        $this->assertTrue($harbourEmployee->fresh()->belongsToCompany($harbour));
        $this->assertSame(1, User::query()->where('email', 'harbour-employee@example.com')->count());
    }

    public function test_invited_person_is_assigned_the_chosen_learning_path_when_they_join(): void
    {
        Mail::fake();

        [$abate, $harbour, $abateAdmin] = $this->twoCompanies();
        $path = LearningPath::factory()->create([
            'company_id' => $abate->id,
            'title' => 'New worker path',
            'deadline_days' => 14,
        ]);
        $lesson = Lesson::factory()->create([
            'company_id' => $abate->id,
            'title' => 'Site rules',
        ]);
        LearningPathLesson::factory()->create([
            'company_id' => $abate->id,
            'learning_path_id' => $path->id,
            'lesson_id' => $lesson->id,
            'position' => 1,
        ]);
        $harbourPath = LearningPath::factory()->create([
            'company_id' => $harbour->id,
            'title' => 'Harbour path',
        ]);

        $this->actingAs($abateAdmin)
            ->from(route('companies.show', $abate))
            ->post(route('companies.invitations.store', $abate), [
                'name' => 'Path Hire',
                'email' => 'path-hire@example.com',
                'role' => Membership::ROLE_EMPLOYEE,
                'learning_path_id' => $harbourPath->id,
            ])
            ->assertRedirect(route('companies.show', $abate))
            ->assertSessionHasErrors('learning_path_id');

        $this->actingAs($abateAdmin)
            ->from(route('companies.show', $abate))
            ->post(route('companies.invitations.store', $abate), [
                'name' => 'Path Hire',
                'email' => 'path-hire@example.com',
                'role' => Membership::ROLE_EMPLOYEE,
                'learning_path_id' => $path->id,
            ])
            ->assertRedirect(route('companies.show', $abate))
            ->assertSessionHas('invitationSent', true);

        $this->assertDatabaseHas('invitations', [
            'company_id' => $abate->id,
            'email' => 'path-hire@example.com',
            'learning_path_id' => $path->id,
        ]);

        $token = $this->tokenFromMail();
        auth()->logout();

        $this->post(route('invitations.accept', $token), [
            'name' => 'Path Hire',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertRedirect(route('companies.show', $abate, absolute: false));

        $user = User::query()->where('email', 'path-hire@example.com')->firstOrFail();
        $assignment = Assignment::query()->withoutGlobalScopes()->where('user_id', $user->id)->first();

        $this->assertNotNull($assignment);
        $this->assertSame($abate->id, $assignment->company_id);
        $this->assertSame($path->id, $assignment->learning_path_id);
        $this->assertSame(now()->addDays(14)->toDateString(), $assignment->due_date?->toDateString());
        Mail::assertSent(PathAssignedMail::class);

        $this->actingAs($user)
            ->get(route('companies.show', $abate))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('assignedPaths.0.title', 'New worker path'));
    }

    public function test_public_registration_is_still_unavailable(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register', [
            'name' => 'Public User',
            'email' => 'public@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertNotFound();

        $this->get(route('signup.create'))->assertOk();
    }

    private function tokenFromMail(): string
    {
        $token = null;

        Mail::assertSent(InvitationMail::class, function (InvitationMail $mail) use (&$token) {
            $token = basename(parse_url($mail->acceptUrl, PHP_URL_PATH) ?: '');

            return $mail->hasTo($mail->invitation->email) && $token !== '';
        });

        $this->assertNotNull($token);

        return $token;
    }

    /**
     * @return array{0: Company, 1: Company, 2: User}
     */
    private function twoCompanies(): array
    {
        $abate = Company::factory()->create([
            'name' => 'Abate and Associates',
            'subdomain' => 'abate',
        ]);
        $harbour = Company::factory()->create([
            'name' => 'Harbour Test Company',
            'subdomain' => 'harbour',
        ]);

        $abateAdmin = User::factory()->create([
            'name' => 'Abate Admin',
            'email' => 'abate-admin@example.com',
        ]);
        $abateEmployee = User::factory()->create([
            'name' => 'Abate Employee',
            'email' => 'abate-employee@example.com',
        ]);
        $harbourAdmin = User::factory()->create([
            'name' => 'Harbour Admin',
            'email' => 'harbour-admin@example.com',
        ]);
        $harbourEmployee = User::factory()->create([
            'name' => 'Harbour Employee',
            'email' => 'harbour-employee@example.com',
        ]);

        Membership::factory()->admin()->create([
            'company_id' => $abate->id,
            'user_id' => $abateAdmin->id,
        ]);
        Membership::factory()->create([
            'company_id' => $abate->id,
            'user_id' => $abateEmployee->id,
        ]);
        Membership::factory()->admin()->create([
            'company_id' => $harbour->id,
            'user_id' => $harbourAdmin->id,
        ]);
        Membership::factory()->create([
            'company_id' => $harbour->id,
            'user_id' => $harbourEmployee->id,
        ]);

        return [$abate, $harbour, $abateAdmin];
    }
}

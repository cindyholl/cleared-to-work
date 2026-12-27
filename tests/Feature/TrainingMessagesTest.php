<?php

namespace Tests\Feature;

use App\Mail\InvitationMail;
use App\Mail\PathAssignedMail;
use App\Mail\PathReminderMail;
use App\Models\Assignment;
use App\Models\Company;
use App\Models\LearningPath;
use App\Models\LearningPathLesson;
use App\Models\Lesson;
use App\Models\Membership;
use App\Models\TextConsent;
use App\Models\TrainingMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TrainingMessagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_cannot_open_or_change_text_settings(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();

        $this->actingAs($employee)
            ->get(route('companies.texts.show', $abate))
            ->assertNotFound();
        $this->actingAs($employee)
            ->post(route('companies.texts.agree', $abate), [
                'mobile' => '416-555-0100',
                'agreed' => '1',
            ])
            ->assertNotFound();
        $this->actingAs($employee)
            ->post(route('companies.texts.stop', $abate), [
                'stop' => 'STOP',
            ])
            ->assertNotFound();

        $this->assertNull($this->membershipMobile($abate, $employee));
        $this->assertNull(TextConsent::query()->withoutGlobalScopes()->first());

        $this->actingAs($abateAdmin)
            ->get(route('companies.texts.show', $abate))
            ->assertOk();
    }

    public function test_assigning_a_path_emails_the_person_and_logs_a_text_after_consent(): void
    {
        Mail::fake();
        Log::spy();

        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        $this->storeMembershipMobile($abate, $employee, '4165550100');
        TextConsent::factory()->create([
            'company_id' => $abate->id,
            'user_id' => $employee->id,
        ]);
        $path = $this->pathWithLesson($abate);

        $this->actingAs($abateAdmin)
            ->post(route('companies.paths.assignments.store', [$abate, $path]), [
                'user_id' => $employee->id,
                'due_date' => now()->addDays(2)->toDateString(),
            ])
            ->assertRedirect();

        Mail::assertSent(PathAssignedMail::class, function (PathAssignedMail $mail) use ($employee) {
            return $mail->hasTo($employee->email)
                && str_contains($mail->body, 'Abate and Associates')
                && str_contains($mail->body, 'New worker path')
                && ! str_contains(strtolower($mail->body), 'password:');
        });

        $this->assertDatabaseHas('training_messages', [
            'company_id' => $abate->id,
            'user_id' => $employee->id,
            'channel' => TrainingMessage::CHANNEL_EMAIL,
            'kind' => TrainingMessage::KIND_ASSIGNED,
            'status' => TrainingMessage::STATUS_SENT,
        ]);
        $this->assertDatabaseHas('training_messages', [
            'company_id' => $abate->id,
            'user_id' => $employee->id,
            'channel' => TrainingMessage::CHANNEL_TEXT,
            'kind' => TrainingMessage::KIND_ASSIGNED,
            'status' => TrainingMessage::STATUS_LOGGED,
            'recipient' => '4165550100',
        ]);

        Log::shouldHaveReceived('info')->withArgs(function (string $message, array $context) {
            return $message === 'Text not sent. No provider is chosen.'
                && $context['to'] === '4165550100'
                && str_starts_with($context['body'], 'Abate and Associates:')
                && str_contains($context['body'], 'New worker path');
        });
    }

    public function test_a_text_is_not_logged_until_the_employee_agrees(): void
    {
        Mail::fake();

        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        $this->storeMembershipMobile($abate, $employee, '4165550100');
        $path = $this->pathWithLesson($abate);

        $this->actingAs($abateAdmin)
            ->post(route('companies.paths.assignments.store', [$abate, $path]), [
                'user_id' => $employee->id,
            ])
            ->assertRedirect();

        Mail::assertSent(PathAssignedMail::class);
        $this->assertDatabaseHas('training_messages', [
            'channel' => TrainingMessage::CHANNEL_TEXT,
            'status' => TrainingMessage::STATUS_SKIPPED,
            'skip_reason' => 'The employee has not agreed to texts.',
        ]);
        $this->assertDatabaseMissing('training_messages', [
            'channel' => TrainingMessage::CHANNEL_TEXT,
            'status' => TrainingMessage::STATUS_LOGGED,
        ]);
    }

    public function test_stop_prevents_a_later_text(): void
    {
        Mail::fake();

        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        $this->storeMembershipMobile($abate, $employee, '4165550100');
        TextConsent::factory()->create([
            'company_id' => $abate->id,
            'user_id' => $employee->id,
        ]);

        $this->actingAs($employee)
            ->post(route('companies.texts.stop', $abate), [
                'stop' => 'STOP',
            ])
            ->assertNotFound();

        TextConsent::query()->withoutGlobalScopes()->first()?->forceFill([
            'stopped_at' => now(),
        ])->save();

        $this->assertNotNull(
            TextConsent::query()->withoutGlobalScopes()->first()?->stopped_at,
        );

        $path = $this->pathWithLesson($abate);

        $this->actingAs($abateAdmin)
            ->post(route('companies.paths.assignments.store', [$abate, $path]), [
                'user_id' => $employee->id,
                'due_date' => now()->addDay()->toDateString(),
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('training_messages', [
            'channel' => TrainingMessage::CHANNEL_TEXT,
            'kind' => TrainingMessage::KIND_ASSIGNED,
            'status' => TrainingMessage::STATUS_SKIPPED,
            'skip_reason' => 'The employee stopped texts.',
        ]);
        $this->assertDatabaseMissing('training_messages', [
            'channel' => TrainingMessage::CHANNEL_TEXT,
            'status' => TrainingMessage::STATUS_LOGGED,
        ]);
    }

    public function test_reminder_is_sent_once_before_the_due_date(): void
    {
        Mail::fake();

        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        $this->storeMembershipMobile($abate, $employee, '4165550100');
        TextConsent::factory()->create([
            'company_id' => $abate->id,
            'user_id' => $employee->id,
        ]);
        $path = $this->pathWithLesson($abate);
        $assignment = Assignment::factory()->create([
            'company_id' => $abate->id,
            'learning_path_id' => $path->id,
            'user_id' => $employee->id,
            'assigned_by' => $abateAdmin->id,
            'due_date' => now()->addDays(2)->toDateString(),
        ]);

        $this->artisan('training:remind')->assertSuccessful();
        $this->artisan('training:remind')->assertSuccessful();

        Mail::assertSent(PathReminderMail::class, 1);
        $this->assertSame(1, TrainingMessage::query()->withoutGlobalScopes()
            ->where('assignment_id', $assignment->id)
            ->where('kind', TrainingMessage::KIND_REMINDER)
            ->where('channel', TrainingMessage::CHANNEL_EMAIL)
            ->count());
        $this->assertDatabaseHas('training_messages', [
            'assignment_id' => $assignment->id,
            'kind' => TrainingMessage::KIND_REMINDER,
            'channel' => TrainingMessage::CHANNEL_TEXT,
            'status' => TrainingMessage::STATUS_LOGGED,
        ]);
    }

    public function test_one_company_cannot_see_another_companys_messages(): void
    {
        Mail::fake();

        [$abate, $harbour, $abateAdmin] = $this->twoCompanies();
        $harbourAdmin = User::query()->where('email', 'harbour-admin@example.com')->firstOrFail();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        $path = $this->pathWithLesson($abate);

        $this->actingAs($abateAdmin)
            ->post(route('companies.paths.assignments.store', [$abate, $path]), [
                'user_id' => $employee->id,
            ])
            ->assertRedirect();

        $this->actingAs($abateAdmin)
            ->get(route('companies.messages.index', $abate))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/messages/index')
                ->has('messages', 2)
                ->where('messages.0.email', 'abate-employee@example.com'));

        $this->actingAs($harbourAdmin)
            ->get(route('companies.messages.index', $abate))
            ->assertNotFound();
        $this->actingAs($harbourAdmin)
            ->get(route('companies.messages.index', $harbour))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('messages', 0));
        $this->actingAs($employee)
            ->get(route('companies.messages.index', $abate))
            ->assertNotFound();
        $this->actingAs($harbourAdmin)
            ->post(route('companies.texts.stop', $abate), [
                'stop' => 'STOP',
            ])
            ->assertNotFound();
    }

    public function test_invitation_can_store_a_mobile(): void
    {
        Mail::fake();

        [$abate, , $abateAdmin] = $this->twoCompanies();

        $this->actingAs($abateAdmin)
            ->post(route('companies.invitations.store', $abate), [
                'name' => 'New Hire',
                'email' => 'new-hire@example.com',
                'role' => Membership::ROLE_EMPLOYEE,
            ])
            ->assertRedirect();

        $token = null;
        Mail::assertSent(InvitationMail::class, function ($mail) use (&$token) {
            $token = basename(parse_url($mail->acceptUrl, PHP_URL_PATH) ?: '');

            return true;
        });

        auth()->logout();

        $this->post(route('invitations.accept', $token), [
            'name' => 'New Hire',
            'mobile' => '6475550199',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertRedirect();

        $newHire = User::query()->where('email', 'new-hire@example.com')->firstOrFail();
        $this->assertSame('6475550199', $this->membershipMobile($abate, $newHire));
    }

    public function test_a_mobile_stays_with_the_company_that_collected_it(): void
    {
        Mail::fake();

        [$abate, $harbour, $abateAdmin] = $this->twoCompanies();
        $harbourAdmin = User::query()->where('email', 'harbour-admin@example.com')->firstOrFail();
        $dual = User::factory()->create([
            'name' => 'Dual Member',
            'email' => 'dual@example.com',
        ]);

        Membership::factory()->create([
            'company_id' => $abate->id,
            'user_id' => $dual->id,
        ]);
        Membership::factory()->create([
            'company_id' => $harbour->id,
            'user_id' => $dual->id,
        ]);

        $this->storeMembershipMobile($abate, $dual, '6475550199');

        $this->assertSame('6475550199', $this->membershipMobile($abate, $dual));
        $this->assertNull($this->membershipMobile($harbour, $dual));

        $harbourMembership = Membership::query()
            ->withoutGlobalScopes()
            ->where('company_id', $harbour->id)
            ->where('user_id', $dual->id)
            ->firstOrFail();
        $abateMembership = Membership::query()
            ->withoutGlobalScopes()
            ->where('company_id', $abate->id)
            ->where('user_id', $dual->id)
            ->firstOrFail();

        $this->actingAs($harbourAdmin)
            ->get(route('companies.people.show', [$harbour, $harbourMembership]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/person')
                ->where('person.mobile', null));

        $this->actingAs($abateAdmin)
            ->get(route('companies.people.show', [$abate, $abateMembership]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/person')
                ->where('person.mobile', '6475550199'));

        $this->actingAs($dual)
            ->get(route('companies.texts.show', $harbour))
            ->assertNotFound();

        $path = $this->pathWithLesson($harbour);

        $this->actingAs($harbourAdmin)
            ->post(route('companies.paths.assignments.store', [$harbour, $path]), [
                'user_id' => $dual->id,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('training_messages', [
            'company_id' => $harbour->id,
            'user_id' => $dual->id,
            'channel' => TrainingMessage::CHANNEL_TEXT,
            'status' => TrainingMessage::STATUS_SKIPPED,
            'skip_reason' => 'No mobile number is stored.',
        ]);
        $this->assertDatabaseMissing('training_messages', [
            'company_id' => $harbour->id,
            'recipient' => '6475550199',
        ]);
    }

    private function storeMembershipMobile(Company $company, User $user, string $mobile): void
    {
        Membership::query()
            ->withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('user_id', $user->id)
            ->update(['mobile' => $mobile]);
    }

    private function membershipMobile(Company $company, User $user): ?string
    {
        return Membership::query()
            ->withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('user_id', $user->id)
            ->value('mobile');
    }

    private function pathWithLesson(Company $company): LearningPath
    {
        $lesson = Lesson::factory()->create([
            'company_id' => $company->id,
            'title' => 'Site rules',
        ]);
        $path = LearningPath::factory()->create([
            'company_id' => $company->id,
            'title' => 'New worker path',
            'deadline_days' => 14,
        ]);
        LearningPathLesson::factory()->create([
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'lesson_id' => $lesson->id,
            'position' => 1,
        ]);

        return $path;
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

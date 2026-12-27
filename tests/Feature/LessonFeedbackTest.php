<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Company;
use App\Models\LearningPath;
use App\Models\LearningPathLesson;
use App\Models\Lesson;
use App\Models\LessonFeedback;
use App\Models\LessonProgress;
use App\Models\Membership;
use App\Models\User;
use App\Support\BillingEvents;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LessonFeedbackTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_can_rate_a_finished_lesson_and_skip_without_blocking_progress(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        [$path, $text, $video] = $this->assignedPath($abate, $abateAdmin, $employee);

        $this->actingAs($employee)
            ->post(route('companies.lessons.complete', [$abate, $text, 'path' => $path->id]))
            ->assertRedirect(route('companies.lessons.show', [$abate, $text, 'path' => $path->id]));

        $this->actingAs($employee)
            ->get(route('companies.lessons.show', [$abate, $text, 'path' => $path->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('completed', true)
                ->where('feedback.ask', false));

        $this->actingAs($employee)
            ->post(route('companies.lessons.feedback.store', [$abate, $text, 'path' => $path->id]), [
                'stars' => 4,
            ])
            ->assertNotFound();

        $this->actingAs($employee)
            ->post(route('companies.lessons.complete', [$abate, $video, 'path' => $path->id]))
            ->assertRedirect();

        $this->actingAs($employee)
            ->get(route('companies.lessons.show', [$abate, $video, 'path' => $path->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('completed', true)
                ->where('feedback.ask', true));

        $this->actingAs($employee)
            ->post(route('companies.lessons.feedback.skip', [$abate, $video, 'path' => $path->id]))
            ->assertRedirect(route('companies.lessons.show', [$abate, $video, 'path' => $path->id]));

        $this->assertDatabaseHas('lesson_feedback', [
            'lesson_id' => $video->id,
            'user_id' => $employee->id,
            'stars' => null,
            'skipped' => true,
        ]);

        $this->actingAs($employee)
            ->post(route('companies.lessons.feedback.store', [$abate, $video, 'path' => $path->id]), [
                'stars' => 4,
            ])
            ->assertRedirect(route('companies.lessons.show', [$abate, $video, 'path' => $path->id]));

        $this->assertDatabaseHas('lesson_feedback', [
            'company_id' => $abate->id,
            'user_id' => $employee->id,
            'lesson_id' => $video->id,
            'stars' => 4,
            'skipped' => false,
            'lesson_type' => Lesson::TYPE_VIDEO,
        ]);

        $this->assertSame(2, LessonProgress::query()->withoutGlobalScopes()->count());
    }

    public function test_rating_is_rejected_before_the_lesson_is_done_and_admins_do_not_create_ratings(): void
    {
        [$abate, $harbour, $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        $harbourEmployee = User::query()->where('email', 'harbour-employee@example.com')->firstOrFail();
        [$path, $text, $video] = $this->assignedPath($abate, $abateAdmin, $employee);

        $this->actingAs($employee)
            ->post(route('companies.lessons.feedback.store', [$abate, $video, 'path' => $path->id]), [
                'stars' => 5,
            ])
            ->assertNotFound();

        $this->actingAs($employee)
            ->post(route('companies.lessons.complete', [$abate, $text, 'path' => $path->id]))
            ->assertRedirect();

        $this->actingAs($employee)
            ->post(route('companies.lessons.feedback.store', [$abate, $text, 'path' => $path->id]), [
                'stars' => 5,
            ])
            ->assertNotFound();

        $this->actingAs($employee)
            ->post(route('companies.lessons.complete', [$abate, $video, 'path' => $path->id]))
            ->assertRedirect();

        $this->actingAs($abateAdmin)
            ->post(route('companies.lessons.feedback.store', [$abate, $video, 'path' => $path->id]), [
                'stars' => 2,
            ])
            ->assertNotFound();

        $this->actingAs($harbourEmployee)
            ->post(route('companies.lessons.feedback.store', [$abate, $video, 'path' => $path->id]), [
                'stars' => 1,
            ])
            ->assertNotFound();

        $this->actingAs($employee)
            ->from(route('companies.lessons.show', [$abate, $video, 'path' => $path->id]))
            ->post(route('companies.lessons.feedback.store', [$abate, $video, 'path' => $path->id]), [
                'stars' => 9,
            ])
            ->assertRedirect(route('companies.lessons.show', [$abate, $video, 'path' => $path->id]))
            ->assertSessionHasErrors('stars');

        $this->assertSame(0, LessonFeedback::query()->withoutGlobalScopes()->count());
    }

    public function test_company_admin_sees_own_averages_and_platform_owner_sees_every_company(): void
    {
        [$abate, $harbour, $abateAdmin] = $this->twoCompanies();
        $harbourAdmin = User::query()->where('email', 'harbour-admin@example.com')->firstOrFail();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        $owner = User::factory()->create();
        $owner->forceFill(['is_platform_owner' => true])->save();
        [$path, $text, $video] = $this->assignedPath($abate, $abateAdmin, $employee);

        $this->actingAs($employee)
            ->post(route('companies.lessons.complete', [$abate, $text, 'path' => $path->id]));
        $this->actingAs($employee)
            ->post(route('companies.lessons.complete', [$abate, $video, 'path' => $path->id]));
        $this->actingAs($employee)
            ->post(route('companies.lessons.feedback.store', [$abate, $video, 'path' => $path->id]), [
                'stars' => 2,
            ]);

        $this->actingAs($abateAdmin)
            ->get(route('companies.lessons.index', $abate))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('lessons.0.title', 'Ladder video')
                ->where('lessons.0.rating_average', 2)
                ->where('lessons.0.rating_count', 1)
                ->missing('lessons.0.user_id'));

        $this->actingAs($harbourAdmin)
            ->get(route('companies.lessons.index', $harbour))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('lessons', 0));

        $this->actingAs($harbourAdmin)
            ->get(route('feedback.index'))
            ->assertNotFound();

        $this->actingAs($employee)
            ->get(route('feedback.index'))
            ->assertNotFound();

        $this->actingAs($owner)
            ->get(route('feedback.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/feedback')
                ->where('lessons.0.company', 'Abate and Associates')
                ->where('lessons.0.lesson', 'Ladder video')
                ->where('lessons.0.average', 2)
                ->where('lessons.0.count', 1)
                ->missing('lessons.0.user'));
    }

    public function test_ratings_stay_labelled_during_trial_and_overdue_and_are_anonymised_after_access_ends(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        [$path, , $video] = $this->assignedPath($abate, $abateAdmin, $employee);
        $assignment = Assignment::query()->withoutGlobalScopes()->where('learning_path_id', $path->id)->firstOrFail();

        LessonProgress::query()->create([
            'company_id' => $abate->id,
            'assignment_id' => $assignment->id,
            'learning_path_id' => $path->id,
            'lesson_id' => $video->id,
            'user_id' => $employee->id,
            'status' => LessonProgress::STATUS_COMPLETED,
            'recorded_by' => LessonProgress::RECORDED_BY_EMPLOYEE,
            'completed_at' => now(),
        ]);

        $abate->forceFill([
            'billing_status' => Company::BILLING_TRIAL,
            'trial_ends_at' => now()->addDay(),
        ])->save();

        $this->actingAs($employee)
            ->post(route('companies.lessons.feedback.store', [$abate, $video, 'path' => $path->id]), [
                'stars' => 3,
            ])
            ->assertRedirect();

        $abate->forceFill(['billing_status' => Company::BILLING_OVERDUE])->save();
        $this->artisan('feedback:anonymise')->assertSuccessful();

        $this->assertDatabaseHas('lesson_feedback', [
            'company_id' => $abate->id,
            'lesson_id' => $video->id,
            'stars' => 3,
            'anonymised_at' => null,
        ]);

        $abate->forceFill([
            'billing_status' => Company::BILLING_TRIAL,
            'trial_ends_at' => now()->subDay(),
        ])->save();

        $this->artisan('feedback:anonymise')->assertSuccessful();

        $feedback = LessonFeedback::query()->withoutGlobalScopes()->firstOrFail();
        $this->assertNull($feedback->company_id);
        $this->assertNull($feedback->user_id);
        $this->assertNull($feedback->assignment_id);
        $this->assertNull($feedback->learning_path_id);
        $this->assertNull($feedback->lesson_id);
        $this->assertSame(3, $feedback->stars);
        $this->assertSame(Lesson::TYPE_VIDEO, $feedback->lesson_type);
        $this->assertNotNull($feedback->anonymised_at);

        $abate->forceFill([
            'billing_status' => Company::BILLING_CURRENT,
            'trial_ends_at' => null,
            'paid_access_ended_at' => null,
        ])->save();

        $this->actingAs($employee)
            ->post(route('companies.lessons.feedback.store', [$abate, $video, 'path' => $path->id]), [
                'stars' => 5,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('lesson_feedback', [
            'company_id' => $abate->id,
            'lesson_id' => $video->id,
            'stars' => 5,
            'anonymised_at' => null,
        ]);
        $this->assertSame(1, LessonFeedback::query()->withoutGlobalScopes()->whereNotNull('anonymised_at')->count());
    }

    public function test_cancelled_subscription_anonymises_ratings_and_a_failed_payment_does_not(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        [$path, $text, $video] = $this->assignedPath($abate, $abateAdmin, $employee);

        $abate->forceFill([
            'billing_status' => Company::BILLING_CURRENT,
            'stripe_subscription_id' => 'sub_abate',
        ])->save();

        $this->actingAs($employee)
            ->post(route('companies.lessons.complete', [$abate, $text, 'path' => $path->id]));
        $this->actingAs($employee)
            ->post(route('companies.lessons.complete', [$abate, $video, 'path' => $path->id]));
        $this->actingAs($employee)
            ->post(route('companies.lessons.feedback.store', [$abate, $video, 'path' => $path->id]), [
                'stars' => 1,
            ]);

        BillingEvents::handle([
            'type' => 'invoice.payment_failed',
            'data' => [
                'object' => [
                    'subscription' => 'sub_abate',
                ],
            ],
        ]);

        $abate->refresh();
        $this->assertSame(Company::BILLING_OVERDUE, $abate->billing_status);
        $this->assertNull($abate->paid_access_ended_at);
        $this->assertDatabaseHas('lesson_feedback', [
            'company_id' => $abate->id,
            'stars' => 1,
            'anonymised_at' => null,
        ]);

        BillingEvents::handle([
            'type' => 'customer.subscription.deleted',
            'data' => [
                'object' => [
                    'id' => 'sub_abate',
                ],
            ],
        ]);

        $abate->refresh();
        $this->assertNotNull($abate->paid_access_ended_at);
        $feedback = LessonFeedback::query()->withoutGlobalScopes()->firstOrFail();
        $this->assertNull($feedback->company_id);
        $this->assertSame(1, $feedback->stars);
        $this->assertNotNull($feedback->anonymised_at);
    }

    public function test_resetting_progress_keeps_the_rating(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        [$path, $text, $video] = $this->assignedPath($abate, $abateAdmin, $employee);
        $assignment = Assignment::query()->withoutGlobalScopes()->where('learning_path_id', $path->id)->firstOrFail();
        $membership = Membership::query()->withoutGlobalScopes()
            ->where('company_id', $abate->id)
            ->where('user_id', $employee->id)
            ->firstOrFail();

        $this->actingAs($employee)
            ->post(route('companies.lessons.complete', [$abate, $text, 'path' => $path->id]));
        $this->actingAs($employee)
            ->post(route('companies.lessons.complete', [$abate, $video, 'path' => $path->id]));
        $this->actingAs($employee)
            ->post(route('companies.lessons.feedback.store', [$abate, $video, 'path' => $path->id]), [
                'stars' => 4,
            ]);

        $this->actingAs($abateAdmin)
            ->post(route('companies.assignments.lessons.reset-progress', [$abate, $assignment, $video]))
            ->assertRedirect();

        $this->assertDatabaseMissing('lesson_progress', [
            'assignment_id' => $assignment->id,
            'lesson_id' => $video->id,
        ]);
        $this->assertDatabaseHas('lesson_feedback', [
            'assignment_id' => $assignment->id,
            'lesson_id' => $video->id,
            'stars' => 4,
        ]);
        $this->assertTrue($membership->exists);
    }

    public function test_signed_policy_does_not_ask_for_a_rating(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        $path = LearningPath::factory()->create([
            'company_id' => $abate->id,
            'title' => 'Policy path',
        ]);
        $policy = Lesson::factory()->create([
            'company_id' => $abate->id,
            'title' => 'Health and safety policy',
            'type' => Lesson::TYPE_POLICY,
            'body' => 'Follow the site rules.',
        ]);
        LearningPathLesson::factory()->create([
            'company_id' => $abate->id,
            'learning_path_id' => $path->id,
            'lesson_id' => $policy->id,
            'position' => 1,
        ]);
        $assignment = Assignment::factory()->create([
            'company_id' => $abate->id,
            'learning_path_id' => $path->id,
            'user_id' => $employee->id,
            'assigned_by' => $abateAdmin->id,
        ]);

        LessonProgress::query()->create([
            'company_id' => $abate->id,
            'assignment_id' => $assignment->id,
            'learning_path_id' => $path->id,
            'lesson_id' => $policy->id,
            'user_id' => $employee->id,
            'status' => LessonProgress::STATUS_COMPLETED,
            'recorded_by' => LessonProgress::RECORDED_BY_POLICY,
            'completed_at' => now(),
        ]);

        $this->actingAs($employee)
            ->get(route('companies.lessons.show', [$abate, $policy, 'path' => $path->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('completed', true)
                ->where('feedback.ask', false));

        $this->actingAs($employee)
            ->post(route('companies.lessons.feedback.store', [$abate, $policy, 'path' => $path->id]), [
                'stars' => 4,
            ])
            ->assertNotFound();
    }

    public function test_finished_quiz_does_not_ask_for_a_rating(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        $path = LearningPath::factory()->create([
            'company_id' => $abate->id,
            'title' => 'Quiz path',
        ]);
        $quiz = Lesson::factory()->create([
            'company_id' => $abate->id,
            'title' => 'Site quiz',
            'type' => Lesson::TYPE_QUIZ,
            'body' => null,
        ]);
        LearningPathLesson::factory()->create([
            'company_id' => $abate->id,
            'learning_path_id' => $path->id,
            'lesson_id' => $quiz->id,
            'position' => 1,
        ]);
        $assignment = Assignment::factory()->create([
            'company_id' => $abate->id,
            'learning_path_id' => $path->id,
            'user_id' => $employee->id,
            'assigned_by' => $abateAdmin->id,
        ]);

        $this->actingAs($employee)
            ->get(route('companies.lessons.show', [$abate, $quiz, 'path' => $path->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('completed', false)
                ->where('feedback.ask', false));

        LessonProgress::query()->create([
            'company_id' => $abate->id,
            'assignment_id' => $assignment->id,
            'learning_path_id' => $path->id,
            'lesson_id' => $quiz->id,
            'user_id' => $employee->id,
            'status' => LessonProgress::STATUS_COMPLETED,
            'recorded_by' => LessonProgress::RECORDED_BY_QUIZ,
            'completed_at' => now(),
        ]);

        $this->actingAs($employee)
            ->get(route('companies.lessons.show', [$abate, $quiz, 'path' => $path->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('completed', true)
                ->where('feedback.ask', false));

        $this->actingAs($employee)
            ->post(route('companies.lessons.feedback.store', [$abate, $quiz, 'path' => $path->id]), [
                'stars' => 4,
            ])
            ->assertNotFound();
    }

    /**
     * @return array{0: LearningPath, 1: Lesson, 2: Lesson}
     */
    private function assignedPath(Company $company, User $admin, User $employee): array
    {
        $text = Lesson::factory()->create([
            'company_id' => $company->id,
            'title' => 'Site rules',
            'type' => Lesson::TYPE_TEXT,
            'body' => 'Read the site rules.',
        ]);
        $video = Lesson::factory()->video()->create([
            'company_id' => $company->id,
            'title' => 'Ladder video',
        ]);
        $path = LearningPath::factory()->create([
            'company_id' => $company->id,
            'title' => 'New worker path',
        ]);

        foreach ([$text, $video] as $index => $lesson) {
            LearningPathLesson::factory()->create([
                'company_id' => $company->id,
                'learning_path_id' => $path->id,
                'lesson_id' => $lesson->id,
                'position' => $index + 1,
            ]);
        }

        Assignment::factory()->create([
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'user_id' => $employee->id,
            'assigned_by' => $admin->id,
        ]);

        return [$path, $text, $video];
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

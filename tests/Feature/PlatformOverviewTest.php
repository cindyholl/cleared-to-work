<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\AudioSection;
use App\Models\AudioSectionProgress;
use App\Models\Company;
use App\Models\LearningPath;
use App\Models\LearningPathLesson;
use App\Models\LearningPathModule;
use App\Models\Lesson;
use App\Models\LessonFeedback;
use App\Models\LessonProgress;
use App\Models\Membership;
use App\Models\PathCertificate;
use App\Models\Payment;
use App\Models\PolicySignoff;
use App\Models\ScormSession;
use App\Models\StarterPathModule;
use App\Models\User;
use App\Support\StarterPathSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PlatformOverviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_sent_to_login(): void
    {
        $this->get(route('overview.show'))->assertRedirect(route('login'));
        $this->get(route('overview.download'))->assertRedirect(route('login'));
    }

    public function test_company_users_cannot_open_the_overview(): void
    {
        $admin = User::factory()->create();
        $employee = User::factory()->create();
        $company = Company::factory()->create();

        Membership::factory()->admin()->create([
            'company_id' => $company->id,
            'user_id' => $admin->id,
        ]);
        Membership::factory()->create([
            'company_id' => $company->id,
            'user_id' => $employee->id,
        ]);

        $this->actingAs($admin)->get(route('overview.show'))->assertNotFound();
        $this->actingAs($employee)->get(route('overview.show'))->assertNotFound();
        $this->actingAs($employee)->get(route('overview.download'))->assertNotFound();
    }

    public function test_platform_owner_sees_training_totals(): void
    {
        $owner = User::factory()->platformOwner()->create();
        [$training, $idle] = $this->companiesWithTraining();

        $this->actingAs($owner)
            ->get(route('overview.show'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('overview')
                ->where('totals.companies', 2)
                ->where('totals.companies_training', 1)
                ->where('totals.companies_paid', 1)
                ->where('totals.learners', 1)
                ->where('totals.assigned_paths', 1)
                ->where('totals.finished_paths', 1)
                ->where('totals.lessons_assigned', 2)
                ->where('totals.lessons_done', 2)
                ->where('totals.lesson_completion', 100)
                ->where('totals.path_completion', 100)
                ->where('totals.rating_average', 4.5)
                ->where('totals.rating_count', 2)
                ->where('totals.rating_skipped', 1)
                ->where('totals.audio_listen_label', '1 min')
                ->where('totals.scorm_time_label', '3 min')
                ->where('totals.scorm_sessions_timed', 1)
                ->where('companies.0.name', $training->name)
                ->where('companies.0.using_training', true)
                ->where('companies.0.lesson_completion', 100)
                ->where('companies.0.rating_average', 5)
                ->where('companies.1.name', $idle->name)
                ->where('companies.1.using_training', false)
                ->has('completions_by_day', 14)
                ->has('modules', 0));
    }

    public function test_platform_owner_sees_module_completion_counts(): void
    {
        $owner = User::factory()->platformOwner()->create();
        $company = Company::factory()->create([
            'name' => 'Northline Training',
            'subdomain' => 'northline',
        ]);
        $done = User::factory()->create([
            'name' => 'Riley Chen',
            'email' => 'module-done@example.com',
        ]);
        $waiting = User::factory()->create([
            'name' => 'Sam Ortiz',
            'email' => 'module-waiting@example.com',
        ]);
        Membership::factory()->create([
            'company_id' => $company->id,
            'user_id' => $done->id,
        ]);
        Membership::factory()->create([
            'company_id' => $company->id,
            'user_id' => $waiting->id,
        ]);

        $starter = StarterPathSync::path();
        $welcomeModule = StarterPathModule::query()->create([
            'starter_path_id' => $starter->id,
            'title' => 'Start here: Welcome',
            'position' => 1,
        ]);
        $safetyModule = StarterPathModule::query()->create([
            'starter_path_id' => $starter->id,
            'title' => 'Worker Health And Safety Awareness',
            'position' => 2,
        ]);

        $path = LearningPath::factory()->create([
            'company_id' => $company->id,
            'title' => 'Ontario Starter Path',
            'is_starter' => true,
            'starter_path_id' => $starter->id,
        ]);
        $companyWelcome = LearningPathModule::query()->create([
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'starter_path_module_id' => $welcomeModule->id,
            'title' => 'Start here: Welcome',
            'position' => 1,
        ]);
        $companySafety = LearningPathModule::query()->create([
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'starter_path_module_id' => $safetyModule->id,
            'title' => 'Worker Health And Safety Awareness',
            'position' => 2,
        ]);

        $welcome = Lesson::factory()->create([
            'company_id' => $company->id,
            'title' => 'Welcome lesson',
            'type' => Lesson::TYPE_TEXT,
        ]);
        $safety = Lesson::factory()->create([
            'company_id' => $company->id,
            'title' => 'Hazard lesson',
            'type' => Lesson::TYPE_TEXT,
        ]);
        $policy = Lesson::factory()->create([
            'company_id' => $company->id,
            'title' => 'Our Policies & Procedures',
            'type' => Lesson::TYPE_POLICY,
        ]);
        $reference = Lesson::factory()->create([
            'company_id' => $company->id,
            'title' => 'Where to get help',
            'type' => Lesson::TYPE_REFERENCE,
        ]);

        LearningPathLesson::factory()->create([
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'learning_path_module_id' => $companyWelcome->id,
            'lesson_id' => $welcome->id,
            'position' => 1,
        ]);
        LearningPathLesson::factory()->create([
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'learning_path_module_id' => $companySafety->id,
            'lesson_id' => $safety->id,
            'position' => 2,
        ]);
        LearningPathLesson::factory()->create([
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'learning_path_module_id' => $companySafety->id,
            'lesson_id' => $policy->id,
            'position' => 3,
        ]);
        LearningPathLesson::factory()->create([
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'learning_path_module_id' => $companySafety->id,
            'lesson_id' => $reference->id,
            'position' => 4,
        ]);

        $doneAssignment = Assignment::factory()->create([
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'user_id' => $done->id,
            'assigned_by' => $done->id,
        ]);
        $waitingAssignment = Assignment::factory()->create([
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'user_id' => $waiting->id,
            'assigned_by' => $waiting->id,
        ]);

        foreach ([$welcome, $safety, $policy] as $lesson) {
            LessonProgress::factory()->create([
                'company_id' => $company->id,
                'assignment_id' => $doneAssignment->id,
                'learning_path_id' => $path->id,
                'lesson_id' => $lesson->id,
                'user_id' => $done->id,
            ]);
        }
        PolicySignoff::query()->create([
            'company_id' => $company->id,
            'assignment_id' => $doneAssignment->id,
            'learning_path_id' => $path->id,
            'lesson_id' => $policy->id,
            'user_id' => $done->id,
            'signed_name' => 'Riley Chen',
            'signed_at' => now(),
        ]);

        LessonProgress::factory()->create([
            'company_id' => $company->id,
            'assignment_id' => $waitingAssignment->id,
            'learning_path_id' => $path->id,
            'lesson_id' => $welcome->id,
            'user_id' => $waiting->id,
        ]);
        LessonProgress::factory()->create([
            'company_id' => $company->id,
            'assignment_id' => $waitingAssignment->id,
            'learning_path_id' => $path->id,
            'lesson_id' => $safety->id,
            'user_id' => $waiting->id,
        ]);
        LessonProgress::factory()->create([
            'company_id' => $company->id,
            'assignment_id' => $waitingAssignment->id,
            'learning_path_id' => $path->id,
            'lesson_id' => $policy->id,
            'user_id' => $waiting->id,
        ]);

        $this->actingAs($owner)
            ->get(route('overview.show'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('overview')
                ->has('modules', 2)
                ->where('modules.0.title', 'Start here: Welcome')
                ->where('modules.0.assigned', 2)
                ->where('modules.0.completed', 2)
                ->where('modules.0.in_progress', 0)
                ->where('modules.0.not_started', 0)
                ->where('modules.0.completion', 100)
                ->where('modules.0.companies.0.name', 'Northline Training')
                ->where('modules.0.companies.0.completed', 2)
                ->where('modules.1.title', 'Worker Health And Safety Awareness')
                ->where('modules.1.assigned', 2)
                ->where('modules.1.completed', 1)
                ->where('modules.1.in_progress', 1)
                ->where('modules.1.not_started', 0)
                ->where('modules.1.completion', 50)
                ->where('modules.1.companies.0.completed', 1)
                ->where('modules.1.companies.0.in_progress', 1));

        $csv = $this->actingAs($owner)
            ->get(route('overview.download'))
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString('"Module completed: Start here: Welcome",2', $csv);
        $this->assertStringContainsString('"Module completed: Worker Health And Safety Awareness",1', $csv);
        $this->assertStringContainsString('"Module completion rate (%): Worker Health And Safety Awareness",50', $csv);
        $this->assertStringNotContainsString($company->name, $csv);
        $this->assertStringNotContainsString($done->name, $csv);
        $this->assertStringNotContainsString($waiting->email, $csv);
    }

    public function test_platform_owner_sees_signup_and_payment_totals(): void
    {
        $owner = User::factory()->platformOwner()->create();
        [$training] = $this->companiesWithTraining();
        $training->forceFill([
            'renewal_date' => now()->addDays(20)->toDateString(),
        ])->save();

        Payment::query()->create([
            'company_id' => $training->id,
            'kind' => Payment::KIND_YEARLY,
            'status' => Payment::STATUS_PAID,
            'amount_cents' => 49500,
            'currency' => 'cad',
            'quantity' => 1,
            'paid_at' => now(),
        ]);
        Payment::query()->create([
            'company_id' => $training->id,
            'kind' => Payment::KIND_SEATS,
            'status' => Payment::STATUS_PAID,
            'amount_cents' => 2000,
            'currency' => 'cad',
            'quantity' => 1,
            'paid_at' => now(),
        ]);
        Payment::query()->create([
            'company_id' => $training->id,
            'kind' => Payment::KIND_COMPLIMENTARY,
            'status' => Payment::STATUS_PAID,
            'amount_cents' => 0,
            'currency' => 'cad',
            'quantity' => 2,
            'reason' => 'Pilot seats',
            'paid_at' => now(),
        ]);
        Payment::query()->create([
            'company_id' => $training->id,
            'kind' => Payment::KIND_SEATS,
            'status' => Payment::STATUS_PENDING,
            'amount_cents' => 2000,
            'currency' => 'cad',
            'quantity' => 1,
        ]);

        $this->actingAs($owner)
            ->get(route('overview.show'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('overview')
                ->where('finance.companies_new', 2)
                ->where('finance.people', 1)
                ->where('finance.companies_renewing', 1)
                ->where('finance.received_label', '$515')
                ->where('finance.payments_paid', 3)
                ->where('finance.payments_pending', 1)
                ->where('finance.complimentary_seats', 2)
                ->has('new_companies', 2)
                ->where('renewals.0.name', $training->name)
                ->where('payments.0.kind', 'Employee seats')
                ->where('payments.0.status', 'Pending')
                ->where('payments.1.kind', 'Complimentary seats')
                ->where('payments.1.amount', '$0')
                ->has('payments', 4));
    }

    public function test_totals_download_leaves_out_company_and_person_names(): void
    {
        $owner = User::factory()->platformOwner()->create();
        [$training] = $this->companiesWithTraining();
        $employee = User::query()->where('email', 'overview-employee@example.com')->firstOrFail();

        $response = $this->actingAs($owner)->get(route('overview.download'));

        $response->assertOk();
        $response->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $csv = $response->streamedContent();

        $this->assertStringContainsString('"Companies using training",1', $csv);
        $this->assertStringContainsString('"Lesson completion rate (%)",100', $csv);
        $this->assertStringContainsString('"Average lesson rating",4.5', $csv);
        $this->assertStringContainsString('"Audio listen minutes",0.7', $csv);
        $this->assertStringContainsString('"Money received (CAD)",0.00', $csv);
        $this->assertStringNotContainsString($training->name, $csv);
        $this->assertStringNotContainsString($employee->name, $csv);
        $this->assertStringNotContainsString($employee->email, $csv);
    }

    /**
     * @return array{0: Company, 1: Company}
     */
    private function companiesWithTraining(): array
    {
        $training = Company::factory()->create([
            'name' => 'Northline Training',
            'subdomain' => 'northline',
        ]);
        $idle = Company::factory()->unpaid()->create([
            'name' => 'Quiet Company',
            'subdomain' => 'quiet',
        ]);

        $employee = User::factory()->create([
            'name' => 'Riley Chen',
            'email' => 'overview-employee@example.com',
        ]);
        Membership::factory()->create([
            'company_id' => $training->id,
            'user_id' => $employee->id,
        ]);

        $path = LearningPath::factory()->create([
            'company_id' => $training->id,
            'title' => 'Site path',
        ]);
        $text = Lesson::factory()->create([
            'company_id' => $training->id,
            'title' => 'Site rules',
            'type' => Lesson::TYPE_TEXT,
        ]);
        $audio = Lesson::factory()->create([
            'company_id' => $training->id,
            'title' => 'Listen first',
            'type' => Lesson::TYPE_AUDIO,
        ]);
        $reference = Lesson::factory()->create([
            'company_id' => $training->id,
            'title' => 'Where to get help',
            'type' => Lesson::TYPE_REFERENCE,
        ]);

        LearningPathLesson::factory()->create([
            'company_id' => $training->id,
            'learning_path_id' => $path->id,
            'lesson_id' => $text->id,
            'position' => 1,
        ]);
        LearningPathLesson::factory()->create([
            'company_id' => $training->id,
            'learning_path_id' => $path->id,
            'lesson_id' => $audio->id,
            'position' => 2,
        ]);
        LearningPathLesson::factory()->create([
            'company_id' => $training->id,
            'learning_path_id' => $path->id,
            'lesson_id' => $reference->id,
            'position' => 3,
        ]);

        $assignment = Assignment::factory()->create([
            'company_id' => $training->id,
            'learning_path_id' => $path->id,
            'user_id' => $employee->id,
            'assigned_by' => $employee->id,
        ]);

        foreach ([$text, $audio] as $lesson) {
            LessonProgress::factory()->create([
                'company_id' => $training->id,
                'assignment_id' => $assignment->id,
                'learning_path_id' => $path->id,
                'lesson_id' => $lesson->id,
                'user_id' => $employee->id,
            ]);
        }

        PathCertificate::factory()->create([
            'company_id' => $training->id,
            'assignment_id' => $assignment->id,
            'user_id' => $employee->id,
            'learning_path_id' => $path->id,
        ]);

        LessonFeedback::factory()->create([
            'company_id' => $training->id,
            'user_id' => $employee->id,
            'assignment_id' => $assignment->id,
            'learning_path_id' => $path->id,
            'lesson_id' => $text->id,
            'stars' => 5,
            'lesson_type' => Lesson::TYPE_TEXT,
        ]);
        LessonFeedback::factory()->create([
            'company_id' => null,
            'user_id' => null,
            'assignment_id' => null,
            'learning_path_id' => null,
            'lesson_id' => null,
            'stars' => 4,
            'lesson_type' => Lesson::TYPE_AUDIO,
            'anonymised_at' => now(),
        ]);
        LessonFeedback::factory()->skipped()->create([
            'company_id' => $training->id,
            'user_id' => $employee->id,
            'assignment_id' => $assignment->id,
            'learning_path_id' => $path->id,
            'lesson_id' => $audio->id,
            'lesson_type' => Lesson::TYPE_AUDIO,
        ]);

        $section = AudioSection::query()->create([
            'company_id' => $training->id,
            'lesson_id' => $audio->id,
            'position' => 1,
            'title' => 'Opening',
            'duration_ms' => 60000,
        ]);
        AudioSectionProgress::query()->create([
            'company_id' => $training->id,
            'assignment_id' => $assignment->id,
            'learning_path_id' => $path->id,
            'lesson_id' => $audio->id,
            'audio_section_id' => $section->id,
            'user_id' => $employee->id,
            'position_ms' => 40000,
            'furthest_ms' => 40000,
            'played_ranges' => [[0, 30000], [40000, 50000]],
        ]);

        $scorm = Lesson::factory()->scorm()->create([
            'company_id' => $training->id,
            'title' => 'Warehouse course',
        ]);
        ScormSession::query()->create([
            'company_id' => $training->id,
            'assignment_id' => $assignment->id,
            'learning_path_id' => $path->id,
            'lesson_id' => $scorm->id,
            'user_id' => $employee->id,
            'cmi' => [
                'cmi.core.total_time' => '0000:02:30.00',
            ],
            'lesson_status' => 'completed',
        ]);

        return [$training, $idle];
    }
}

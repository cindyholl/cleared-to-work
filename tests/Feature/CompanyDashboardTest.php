<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Company;
use App\Models\LearningPath;
use App\Models\LearningPathLesson;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CompanyDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_admin_sees_completion_dashboard_on_the_company_page(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        [$path, $text] = $this->assignedPath(
            $abate,
            $abateAdmin,
            $employee,
            now()->subDay()->toDateString(),
        );

        $assignment = Assignment::query()->where('user_id', $employee->id)->firstOrFail();

        LessonProgress::factory()->create([
            'company_id' => $abate->id,
            'assignment_id' => $assignment->id,
            'learning_path_id' => $path->id,
            'lesson_id' => $text->id,
            'user_id' => $employee->id,
            'completed_at' => now(),
        ]);

        $this->actingAs($abateAdmin)
            ->get(route('companies.show', $abate))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/show')
                ->where('dashboard.people', 2)
                ->where('dashboard.assigned_paths', 1)
                ->where('dashboard.finished_paths', 0)
                ->where('dashboard.overdue_paths', 1)
                ->where('dashboard.lessons_done', 1)
                ->where('dashboard.people_without_path', 1)
                ->where('dashboard.status_counts.0.label', 'Done')
                ->where('dashboard.status_counts.0.value', 0)
                ->where('dashboard.status_counts.1.label', 'Ready to sign')
                ->where('dashboard.status_counts.1.value', 0)
                ->where('dashboard.status_counts.2.label', 'In progress')
                ->where('dashboard.status_counts.2.value', 1)
                ->where('dashboard.path_completion.0.title', 'New worker path')
                ->where('dashboard.path_completion.0.assigned', 1)
                ->where('dashboard.path_completion.0.finished', 0)
                ->where('dashboard.path_completion.0.percent', 33)
                ->where('dashboard.still_to_finish.0.name', 'Abate Employee')
                ->where('dashboard.still_to_finish.0.overdue', true)
                ->where('dashboard.recent_completions.0.lesson', 'Site rules')
                ->has('dashboard.completions_by_day', 14));
    }

    public function test_employee_does_not_receive_the_company_dashboard(): void
    {
        [$abate] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();

        $this->actingAs($employee)
            ->get(route('companies.show', $abate))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/show')
                ->where('dashboard', null)
                ->missing('people'));
    }

    public function test_dashboard_does_not_include_another_companys_progress(): void
    {
        [$abate, $harbour, $abateAdmin, $harbourAdmin] = $this->twoCompanies();
        $harbourEmployee = User::query()->where('email', 'harbour-employee@example.com')->firstOrFail();
        $this->assignedPath($harbour, $harbourAdmin, $harbourEmployee);

        $this->actingAs($abateAdmin)
            ->get(route('companies.show', $abate))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('dashboard.assigned_paths', 0)
                ->where('dashboard.lessons_done', 0)
                ->has('dashboard.path_completion', 0)
                ->has('dashboard.still_to_finish', 0));
    }

    public function test_platform_owner_can_see_the_company_dashboard(): void
    {
        [$abate] = $this->twoCompanies();
        $owner = User::factory()->platformOwner()->create();

        $this->actingAs($owner)
            ->get(route('companies.show', $abate))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canManageTraining', true)
                ->where('dashboard.people', 2)
                ->where('dashboard.assigned_paths', 0));
    }

    /**
     * @return array{0: LearningPath, 1: Lesson, 2: Lesson, 3: Lesson}
     */
    private function assignedPath(
        Company $company,
        User $admin,
        User $employee,
        ?string $dueDate = null,
    ): array {
        $text = Lesson::factory()->create([
            'company_id' => $company->id,
            'title' => 'Site rules',
        ]);
        $video = Lesson::factory()->video()->create([
            'company_id' => $company->id,
            'title' => 'Ladder video',
        ]);
        $link = Lesson::factory()->link()->create([
            'company_id' => $company->id,
            'title' => 'WHMIS course',
        ]);
        $path = LearningPath::factory()->create([
            'company_id' => $company->id,
            'title' => 'New worker path',
        ]);

        foreach ([$text, $video, $link] as $index => $lesson) {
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
            'due_date' => $dueDate,
        ]);

        return [$path, $text, $video, $link];
    }

    /**
     * @return array{0: Company, 1: Company, 2: User, 3: User}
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

        return [$abate, $harbour, $abateAdmin, $harbourAdmin];
    }
}

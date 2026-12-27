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

class LessonProgressTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_sees_assigned_path_progress_and_can_complete_lessons(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        [$path, $text, $video, $link] = $this->assignedPath($abate, $abateAdmin, $employee);

        $this->actingAs($employee)
            ->get(route('companies.show', $abate))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/show')
                ->where('assignedPaths.0.title', 'New worker path')
                ->where('assignedPaths.0.progress', '0 of 3 done')
                ->where('assignedPaths.0.status', 'Not started')
                ->where('assignedPaths.0.percent', 0)
                ->where('assignedPaths.0.done', 0)
                ->where('assignedPaths.0.total', 3)
                ->where('assignedPaths.0.lessons.0.title', 'Site rules')
                ->where('assignedPaths.0.lessons.0.done', false)
                ->where('assignedPaths.0.next_lesson.title', 'Site rules'));

        $this->actingAs($employee)
            ->get(route('companies.paths.show', [$abate, $path]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/paths/show')
                ->where('progress.label', '0 of 3 done')
                ->where('progress.status', 'Not started')
                ->where('progress.percent', 0)
                ->where('lessons.0.done', false)
                ->missing('agreement'));

        $this->actingAs($employee)
            ->get(route('companies.lessons.show', [$abate, $text]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canComplete', true)
                ->where('completed', false)
                ->where('returnPath.id', $path->id)
                ->where('returnPath.title', 'New worker path'));

        $this->actingAs($employee)
            ->from(route('companies.lessons.show', [$abate, $text, 'path' => $path->id]))
            ->post(route('companies.lessons.complete', [$abate, $text, 'path' => $path->id]))
            ->assertRedirect(route('companies.lessons.show', [$abate, $text, 'path' => $path->id]));

        $this->actingAs($employee)
            ->post(route('companies.lessons.complete', [$abate, $video, 'path' => $path->id]))
            ->assertRedirect(route('companies.lessons.show', [$abate, $video, 'path' => $path->id]));

        $this->actingAs($employee)
            ->get(route('companies.lessons.show', [$abate, $link]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('lesson.type', Lesson::TYPE_LINK)
                ->where('canComplete', true)
                ->where('completed', false));

        $this->actingAs($employee)
            ->post(route('companies.lessons.complete', [$abate, $link, 'path' => $path->id]))
            ->assertRedirect(route('companies.lessons.show', [$abate, $link, 'path' => $path->id]));

        $this->assertSame(3, LessonProgress::query()->withoutGlobalScopes()->count());
        $this->assertDatabaseHas('lesson_progress', [
            'company_id' => $abate->id,
            'lesson_id' => $text->id,
            'user_id' => $employee->id,
            'status' => LessonProgress::STATUS_COMPLETED,
            'recorded_by' => LessonProgress::RECORDED_BY_EMPLOYEE,
        ]);

        $this->actingAs($employee)
            ->get(route('companies.paths.show', [$abate, $path]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('progress.label', '3 of 3 done')
                ->where('progress.status', 'Ready to sign')
                ->where('progress.percent', 100)
                ->where('lessons.0.done', true)
                ->where('lessons.1.done', true)
                ->where('lessons.2.done', true));

        $this->actingAs($employee)
            ->get(route('companies.lessons.show', [$abate, $link]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('completed', true));
    }

    public function test_completing_a_lesson_twice_keeps_one_record(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        [, $text] = $this->assignedPath($abate, $abateAdmin, $employee);

        $this->actingAs($employee)
            ->post(route('companies.lessons.complete', [$abate, $text]))
            ->assertRedirect();

        $first = LessonProgress::query()->withoutGlobalScopes()->firstOrFail();

        $this->actingAs($employee)
            ->post(route('companies.lessons.complete', [$abate, $text]))
            ->assertRedirect();

        $this->assertSame(1, LessonProgress::query()->withoutGlobalScopes()->count());
        $this->assertTrue($first->completed_at->equalTo(
            LessonProgress::query()->withoutGlobalScopes()->firstOrFail()->completed_at,
        ));
    }

    public function test_one_company_cannot_see_or_complete_another_companys_progress(): void
    {
        [$abate, $harbour, $abateAdmin] = $this->twoCompanies();
        $abateEmployee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        $harbourAdmin = User::query()->where('email', 'harbour-admin@example.com')->firstOrFail();
        $harbourEmployee = User::query()->where('email', 'harbour-employee@example.com')->firstOrFail();

        [$abatePath, $abateLesson] = $this->assignedPath($abate, $abateAdmin, $abateEmployee);
        $harbourLesson = Lesson::factory()->create([
            'company_id' => $harbour->id,
            'title' => 'Harbour dock rules',
        ]);
        $harbourPath = LearningPath::factory()->create([
            'company_id' => $harbour->id,
            'title' => 'Harbour path',
        ]);
        LearningPathLesson::factory()->create([
            'company_id' => $harbour->id,
            'learning_path_id' => $harbourPath->id,
            'lesson_id' => $harbourLesson->id,
            'position' => 1,
        ]);
        $harbourAssignment = Assignment::factory()->create([
            'company_id' => $harbour->id,
            'learning_path_id' => $harbourPath->id,
            'user_id' => $harbourEmployee->id,
            'assigned_by' => $harbourAdmin->id,
        ]);

        $this->actingAs($abateEmployee)
            ->post(route('companies.lessons.complete', [$abate, $abateLesson]))
            ->assertRedirect();

        $this->actingAs($harbourEmployee)
            ->post(route('companies.lessons.complete', [$abate, $abateLesson]))
            ->assertNotFound();

        $this->actingAs($harbourEmployee)
            ->post(route('companies.lessons.complete', [$harbour, $abateLesson]))
            ->assertNotFound();

        $this->actingAs($harbourAdmin)
            ->get(route('companies.paths.show', [$abate, $abatePath]))
            ->assertNotFound();

        $this->actingAs($harbourEmployee)
            ->get(route('companies.show', $harbour))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('assignedPaths', 1)
                ->where('assignedPaths.0.title', 'Harbour path')
                ->where('assignedPaths.0.progress', '0 of 1 done')
                ->where('assignedPaths.0.lessons.0.title', 'Harbour dock rules')
                ->missing('assignedPaths.1'));

        $this->actingAs($abateEmployee)
            ->get(route('companies.paths.show', [$harbour, $harbourPath]))
            ->assertNotFound();

        $this->assertDatabaseMissing('lesson_progress', [
            'assignment_id' => $harbourAssignment->id,
        ]);
        $this->assertSame(1, LessonProgress::query()->withoutGlobalScopes()->count());
    }

    public function test_unassigned_employee_cannot_complete_a_lesson(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        $casey = User::factory()->create([
            'name' => 'Casey Nguyen',
            'email' => 'casey@example.com',
        ]);
        Membership::factory()->create([
            'company_id' => $abate->id,
            'user_id' => $casey->id,
        ]);
        [, $text] = $this->assignedPath($abate, $abateAdmin, $employee);

        $this->actingAs($casey)
            ->post(route('companies.lessons.complete', [$abate, $text]))
            ->assertNotFound();

        $this->actingAs($abateAdmin)
            ->post(route('companies.lessons.complete', [$abate, $text]))
            ->assertNotFound();

        $this->assertSame(0, LessonProgress::query()->withoutGlobalScopes()->count());
    }

    /**
     * @return array{0: LearningPath, 1: Lesson, 2: Lesson, 3: Lesson}
     */
    private function assignedPath(Company $company, User $admin, User $employee): array
    {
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
        ]);

        return [$path, $text, $video, $link];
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

<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\AudioSection;
use App\Models\AudioSectionProgress;
use App\Models\AuditLog;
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

class LessonMarkTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_owner_can_mark_a_lesson_done_and_the_next_lesson_opens(): void
    {
        [$company, $admin, $employee, $path, $first, $second, $assignment, $membership] = $this->assignedPath();
        $owner = User::factory()->platformOwner()->create();

        $this->actingAs($owner)
            ->get(route('companies.records.index', $company))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/records/index')
                ->where('canMarkLessonsDone', true));

        $this->actingAs($owner)
            ->get(route('companies.people.show', [$company, $membership]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/person')
                ->where('canMarkLessonsDone', true)
                ->where('assignments.0.lessons.0.done', false));

        $this->actingAs($employee)
            ->get(route('companies.lessons.show', [$company, $second, 'path' => $path->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('sequenceBlocked', true));

        $this->actingAs($owner)
            ->from(route('companies.people.show', [$company, $membership]))
            ->post(route('companies.assignments.lessons.mark-progress', [$company, $assignment, $first]))
            ->assertRedirect(route('companies.people.show', [$company, $membership]));

        $this->assertDatabaseHas('lesson_progress', [
            'assignment_id' => $assignment->id,
            'lesson_id' => $first->id,
            'user_id' => $employee->id,
            'status' => LessonProgress::STATUS_COMPLETED,
            'recorded_by' => LessonProgress::RECORDED_BY_PLATFORM,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'company_id' => $company->id,
            'user_id' => $employee->id,
            'changed_by' => $owner->id,
            'action' => AuditLog::ACTION_LESSON_MARKED,
            'details' => 'Marked Site rules done on New worker path for Abate Employee',
        ]);

        $this->actingAs($employee)
            ->get(route('companies.lessons.show', [$company, $second, 'path' => $path->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('sequenceBlocked', false)
                ->where('completed', false));

        $this->actingAs($employee)
            ->get(route('companies.lessons.show', [$company, $first, 'path' => $path->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('completed', true)
                ->where('completionLabel', 'Marked done by the platform owner'));

        $this->assertNotNull($admin);
    }

    public function test_company_admin_and_employee_cannot_mark_a_lesson_done(): void
    {
        [$company, $admin, $employee, , $first, , $assignment, $membership] = $this->assignedPath();

        $this->actingAs($admin)
            ->get(route('companies.records.index', $company))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('canMarkLessonsDone', false));

        $this->actingAs($admin)
            ->get(route('companies.people.show', [$company, $membership]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('canMarkLessonsDone', false));

        $this->actingAs($admin)
            ->post(route('companies.assignments.lessons.mark-progress', [$company, $assignment, $first]))
            ->assertForbidden();

        $this->actingAs($employee)
            ->post(route('companies.assignments.lessons.mark-progress', [$company, $assignment, $first]))
            ->assertForbidden();

        $this->assertDatabaseMissing('lesson_progress', [
            'assignment_id' => $assignment->id,
            'lesson_id' => $first->id,
        ]);
    }

    public function test_marking_an_audio_lesson_done_also_marks_its_sections(): void
    {
        [$company, , $employee, $path, , , $assignment] = $this->assignedPath();
        $owner = User::factory()->platformOwner()->create();
        $audio = Lesson::factory()->create([
            'company_id' => $company->id,
            'title' => 'Site audio',
            'type' => Lesson::TYPE_AUDIO,
        ]);
        $section = AudioSection::query()->create([
            'company_id' => $company->id,
            'lesson_id' => $audio->id,
            'position' => 1,
            'title' => 'Site audio',
            'duration_ms' => 12000,
            'phone_needed' => true,
        ]);
        LearningPathLesson::factory()->create([
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'lesson_id' => $audio->id,
            'position' => 3,
        ]);

        $this->actingAs($owner)
            ->post(route('companies.assignments.lessons.mark-progress', [$company, $assignment, $audio]))
            ->assertRedirect();

        $this->assertDatabaseHas('lesson_progress', [
            'assignment_id' => $assignment->id,
            'lesson_id' => $audio->id,
            'recorded_by' => LessonProgress::RECORDED_BY_PLATFORM,
        ]);
        $progress = AudioSectionProgress::query()
            ->withoutGlobalScopes()
            ->where('assignment_id', $assignment->id)
            ->where('audio_section_id', $section->id)
            ->firstOrFail();
        $this->assertNotNull($progress->completed_at);
        $this->assertNotNull($progress->phone_needed_viewed_at);
        $this->assertSame(12000, $progress->furthest_ms);
        $this->assertSame($employee->id, $progress->user_id);
    }

    public function test_marking_a_finished_lesson_keeps_the_original_record(): void
    {
        [$company, , $employee, , $first, , $assignment] = $this->assignedPath();
        $owner = User::factory()->platformOwner()->create();
        LessonProgress::factory()->create([
            'company_id' => $company->id,
            'assignment_id' => $assignment->id,
            'learning_path_id' => $assignment->learning_path_id,
            'lesson_id' => $first->id,
            'user_id' => $employee->id,
            'recorded_by' => LessonProgress::RECORDED_BY_EMPLOYEE,
        ]);

        $this->actingAs($owner)
            ->post(route('companies.assignments.lessons.mark-progress', [$company, $assignment, $first]))
            ->assertRedirect();

        $this->assertDatabaseHas('lesson_progress', [
            'assignment_id' => $assignment->id,
            'lesson_id' => $first->id,
            'recorded_by' => LessonProgress::RECORDED_BY_EMPLOYEE,
        ]);
        $this->assertDatabaseMissing('audit_logs', [
            'action' => AuditLog::ACTION_LESSON_MARKED,
        ]);
    }

    /**
     * @return array{0: Company, 1: User, 2: User, 3: LearningPath, 4: Lesson, 5: Lesson, 6: Assignment, 7: Membership}
     */
    private function assignedPath(): array
    {
        $company = Company::factory()->create([
            'name' => 'Abate and Associates',
            'subdomain' => 'abate',
        ]);
        $admin = User::factory()->create([
            'name' => 'Abate Admin',
            'email' => 'abate-admin@example.com',
        ]);
        $employee = User::factory()->create([
            'name' => 'Abate Employee',
            'email' => 'abate-employee@example.com',
        ]);
        Membership::factory()->admin()->create([
            'company_id' => $company->id,
            'user_id' => $admin->id,
        ]);
        $membership = Membership::factory()->create([
            'company_id' => $company->id,
            'user_id' => $employee->id,
        ]);
        $first = Lesson::factory()->create([
            'company_id' => $company->id,
            'title' => 'Site rules',
            'type' => Lesson::TYPE_TEXT,
        ]);
        $second = Lesson::factory()->create([
            'company_id' => $company->id,
            'title' => 'Ladder video',
            'type' => Lesson::TYPE_VIDEO,
        ]);
        $path = LearningPath::factory()->create([
            'company_id' => $company->id,
            'title' => 'New worker path',
        ]);
        LearningPathLesson::factory()->create([
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'lesson_id' => $first->id,
            'position' => 1,
        ]);
        LearningPathLesson::factory()->create([
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'lesson_id' => $second->id,
            'position' => 2,
        ]);
        $assignment = Assignment::factory()->create([
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'user_id' => $employee->id,
            'assigned_by' => $admin->id,
        ]);

        return [$company, $admin, $employee, $path, $first, $second, $assignment, $membership];
    }
}

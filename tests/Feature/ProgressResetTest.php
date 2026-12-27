<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\Certificate;
use App\Models\Company;
use App\Models\LearningPath;
use App\Models\LearningPathLesson;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Membership;
use App\Models\PathCertificate;
use App\Models\ScormSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProgressResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_admin_can_reset_one_assigned_path(): void
    {
        Storage::fake('local');
        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        $membership = $this->membership($abate, $employee);
        [$path, $lesson, $assignment] = $this->assignedCompletedPath($abate, $abateAdmin, $employee, 'New worker path');
        $this->scormSession($abate, $assignment, $path, $lesson, $employee);
        $certificate = Certificate::query()->withoutGlobalScopes()->where('assignment_id', $assignment->id)->firstOrFail();
        Storage::disk('local')->put($certificate->disk_path, 'proof');

        $this->actingAs($abateAdmin)
            ->get(route('companies.people.show', [$abate, $membership]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/person')
                ->where('canResetProgress', true)
                ->where('assignments.0.title', 'New worker path')
                ->where('assignments.0.progress', '1 of 1 done')
                ->where('assignments.0.status', 'Done')
                ->where('assignments.0.lessons.0.title', 'New worker path lesson')
                ->where('assignments.0.lessons.0.done', true));

        $this->actingAs($abateAdmin)
            ->from(route('companies.people.show', [$abate, $membership]))
            ->post(route('companies.assignments.reset-progress', [$abate, $assignment]))
            ->assertRedirect(route('companies.people.show', [$abate, $membership]));

        $this->assertDatabaseHas('assignments', [
            'id' => $assignment->id,
            'user_id' => $employee->id,
            'learning_path_id' => $path->id,
        ]);
        $this->assertDatabaseMissing('lesson_progress', [
            'assignment_id' => $assignment->id,
            'lesson_id' => $lesson->id,
        ]);
        $this->assertDatabaseMissing('scorm_sessions', [
            'assignment_id' => $assignment->id,
            'lesson_id' => $lesson->id,
        ]);
        $this->assertDatabaseMissing('certificates', [
            'id' => $certificate->id,
        ]);
        $this->assertDatabaseMissing('path_certificates', [
            'assignment_id' => $assignment->id,
        ]);
        $this->assertFalse(Storage::disk('local')->exists($certificate->disk_path));
        $this->assertDatabaseHas('audit_logs', [
            'company_id' => $abate->id,
            'user_id' => $employee->id,
            'changed_by' => $abateAdmin->id,
            'action' => AuditLog::ACTION_PROGRESS_RESET,
            'details' => 'Reset New worker path for Abate Employee',
        ]);

        $this->actingAs($employee)
            ->get(route('companies.paths.show', [$abate, $path]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('progress.label', '0 of 1 done')
                ->where('progress.status', 'Not started')
                ->where('lessons.0.done', false));

        $this->actingAs($employee)
            ->post(route('companies.lessons.complete', [$abate, $lesson, 'path' => $path->id]))
            ->assertRedirect();

        $this->assertDatabaseHas('lesson_progress', [
            'assignment_id' => $assignment->id,
            'lesson_id' => $lesson->id,
            'status' => LessonProgress::STATUS_COMPLETED,
        ]);
    }

    public function test_company_admin_can_reset_one_lesson_and_keep_the_rest_of_the_path(): void
    {
        Storage::fake('local');
        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        $membership = $this->membership($abate, $employee);
        [$path, $firstLesson, $secondLesson, $assignment] = $this->assignedCompletedPathWithTwoLessons($abate, $abateAdmin, $employee);
        $firstCertificate = Certificate::query()->withoutGlobalScopes()->where('lesson_id', $firstLesson->id)->firstOrFail();
        Storage::disk('local')->put($firstCertificate->disk_path, 'proof');

        $this->actingAs($abateAdmin)
            ->from(route('companies.people.show', [$abate, $membership]))
            ->post(route('companies.assignments.lessons.reset-progress', [$abate, $assignment, $firstLesson]))
            ->assertRedirect(route('companies.people.show', [$abate, $membership]));

        $this->assertDatabaseMissing('lesson_progress', [
            'assignment_id' => $assignment->id,
            'lesson_id' => $firstLesson->id,
        ]);
        $this->assertDatabaseHas('lesson_progress', [
            'assignment_id' => $assignment->id,
            'lesson_id' => $secondLesson->id,
            'status' => LessonProgress::STATUS_COMPLETED,
        ]);
        $this->assertDatabaseMissing('certificates', [
            'id' => $firstCertificate->id,
        ]);
        $this->assertDatabaseHas('certificates', [
            'lesson_id' => $secondLesson->id,
            'user_id' => $employee->id,
        ]);
        $this->assertDatabaseMissing('path_certificates', [
            'assignment_id' => $assignment->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'company_id' => $abate->id,
            'user_id' => $employee->id,
            'changed_by' => $abateAdmin->id,
            'action' => AuditLog::ACTION_PROGRESS_RESET,
            'details' => 'Reset Site rules on New worker path for Abate Employee',
        ]);

        $this->actingAs($employee)
            ->get(route('companies.paths.show', [$abate, $path]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('progress.label', '1 of 2 done')
                ->where('progress.status', 'In progress')
                ->where('lessons.0.done', false)
                ->where('lessons.1.done', true));
    }

    public function test_platform_owner_can_reset_one_lesson(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();
        $owner = User::factory()->platformOwner()->create();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        [, $firstLesson, $secondLesson, $assignment] = $this->assignedCompletedPathWithTwoLessons($abate, $abateAdmin, $employee);

        $this->actingAs($owner)
            ->post(route('companies.assignments.lessons.reset-progress', [$abate, $assignment, $secondLesson]))
            ->assertRedirect();

        $this->assertDatabaseHas('lesson_progress', [
            'assignment_id' => $assignment->id,
            'lesson_id' => $firstLesson->id,
            'status' => LessonProgress::STATUS_COMPLETED,
        ]);
        $this->assertDatabaseMissing('lesson_progress', [
            'assignment_id' => $assignment->id,
            'lesson_id' => $secondLesson->id,
        ]);
    }

    public function test_platform_owner_can_reset_all_progress_for_a_person(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();
        $owner = User::factory()->platformOwner()->create();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        $membership = $this->membership($abate, $employee);
        [, $firstLesson, $firstAssignment] = $this->assignedCompletedPath($abate, $abateAdmin, $employee, 'New worker path');
        [, $secondLesson, $secondAssignment] = $this->assignedCompletedPath($abate, $abateAdmin, $employee, 'Site check path');

        $this->actingAs($owner)
            ->from(route('companies.people.show', [$abate, $membership]))
            ->post(route('companies.people.reset-progress', [$abate, $membership]))
            ->assertRedirect(route('companies.people.show', [$abate, $membership]));

        $this->assertDatabaseHas('assignments', ['id' => $firstAssignment->id]);
        $this->assertDatabaseHas('assignments', ['id' => $secondAssignment->id]);
        $this->assertDatabaseMissing('lesson_progress', [
            'assignment_id' => $firstAssignment->id,
            'lesson_id' => $firstLesson->id,
        ]);
        $this->assertDatabaseMissing('lesson_progress', [
            'assignment_id' => $secondAssignment->id,
            'lesson_id' => $secondLesson->id,
        ]);
        $this->assertSame(2, AuditLog::query()->withoutGlobalScopes()->where('action', AuditLog::ACTION_PROGRESS_RESET)->count());
    }

    public function test_an_employee_cannot_reset_progress(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        $membership = $this->membership($abate, $employee);
        [, $lesson, $assignment] = $this->assignedCompletedPath($abate, $abateAdmin, $employee, 'New worker path');

        $this->actingAs($employee)
            ->post(route('companies.assignments.reset-progress', [$abate, $assignment]))
            ->assertForbidden();

        $this->actingAs($employee)
            ->post(route('companies.assignments.lessons.reset-progress', [$abate, $assignment, $lesson]))
            ->assertForbidden();

        $this->actingAs($employee)
            ->post(route('companies.people.reset-progress', [$abate, $membership]))
            ->assertForbidden();

        $this->assertDatabaseHas('lesson_progress', [
            'assignment_id' => $assignment->id,
            'lesson_id' => $lesson->id,
            'status' => LessonProgress::STATUS_COMPLETED,
        ]);
    }

    public function test_another_company_cannot_reset_progress(): void
    {
        [$abate, $harbour, $abateAdmin] = $this->twoCompanies();
        $harbourAdmin = User::query()->where('email', 'harbour-admin@example.com')->firstOrFail();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        $membership = $this->membership($abate, $employee);
        [, $lesson, $assignment] = $this->assignedCompletedPath($abate, $abateAdmin, $employee, 'New worker path');

        $this->actingAs($harbourAdmin)
            ->post(route('companies.assignments.reset-progress', [$abate, $assignment]))
            ->assertNotFound();

        $this->actingAs($harbourAdmin)
            ->post(route('companies.assignments.lessons.reset-progress', [$abate, $assignment, $lesson]))
            ->assertNotFound();

        $this->actingAs($harbourAdmin)
            ->post(route('companies.people.reset-progress', [$abate, $membership]))
            ->assertNotFound();

        $otherLesson = Lesson::factory()->create([
            'company_id' => $abate->id,
            'title' => 'Not on this path',
        ]);

        $this->actingAs($abateAdmin)
            ->post(route('companies.assignments.lessons.reset-progress', [$abate, $assignment, $otherLesson]))
            ->assertNotFound();

        $this->actingAs($abateAdmin)
            ->post(route('companies.assignments.reset-progress', [$harbour, $assignment]))
            ->assertNotFound();

        $this->assertDatabaseHas('lesson_progress', [
            'assignment_id' => $assignment->id,
            'lesson_id' => $lesson->id,
            'status' => LessonProgress::STATUS_COMPLETED,
        ]);
    }

    /**
     * @return array{0: LearningPath, 1: Lesson, 2: Assignment}
     */
    private function assignedCompletedPath(Company $company, User $admin, User $employee, string $title): array
    {
        $lesson = Lesson::factory()->create([
            'company_id' => $company->id,
            'title' => $title.' lesson',
        ]);
        $path = LearningPath::factory()->create([
            'company_id' => $company->id,
            'title' => $title,
        ]);
        LearningPathLesson::factory()->create([
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'lesson_id' => $lesson->id,
            'position' => 1,
        ]);
        $assignment = Assignment::factory()->create([
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'user_id' => $employee->id,
            'assigned_by' => $admin->id,
            'due_date' => '2027-01-07',
        ]);
        LessonProgress::factory()->create([
            'company_id' => $company->id,
            'assignment_id' => $assignment->id,
            'learning_path_id' => $path->id,
            'lesson_id' => $lesson->id,
            'user_id' => $employee->id,
        ]);
        Certificate::factory()->create([
            'company_id' => $company->id,
            'user_id' => $employee->id,
            'lesson_id' => $lesson->id,
            'assignment_id' => $assignment->id,
            'disk_path' => 'certificates/'.$assignment->id.'.pdf',
        ]);
        PathCertificate::factory()->create([
            'company_id' => $company->id,
            'assignment_id' => $assignment->id,
            'user_id' => $employee->id,
            'learning_path_id' => $path->id,
            'signed_name' => $employee->name,
        ]);

        return [$path, $lesson, $assignment];
    }

    /**
     * @return array{0: LearningPath, 1: Lesson, 2: Lesson, 3: Assignment}
     */
    private function assignedCompletedPathWithTwoLessons(Company $company, User $admin, User $employee): array
    {
        $firstLesson = Lesson::factory()->create([
            'company_id' => $company->id,
            'title' => 'Site rules',
        ]);
        $secondLesson = Lesson::factory()->create([
            'company_id' => $company->id,
            'title' => 'Ladder video',
        ]);
        $path = LearningPath::factory()->create([
            'company_id' => $company->id,
            'title' => 'New worker path',
        ]);
        LearningPathLesson::factory()->create([
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'lesson_id' => $firstLesson->id,
            'position' => 1,
        ]);
        LearningPathLesson::factory()->create([
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'lesson_id' => $secondLesson->id,
            'position' => 2,
        ]);
        $assignment = Assignment::factory()->create([
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'user_id' => $employee->id,
            'assigned_by' => $admin->id,
            'due_date' => '2027-01-07',
        ]);

        foreach ([$firstLesson, $secondLesson] as $lesson) {
            LessonProgress::factory()->create([
                'company_id' => $company->id,
                'assignment_id' => $assignment->id,
                'learning_path_id' => $path->id,
                'lesson_id' => $lesson->id,
                'user_id' => $employee->id,
            ]);
            Certificate::factory()->create([
                'company_id' => $company->id,
                'user_id' => $employee->id,
                'lesson_id' => $lesson->id,
                'assignment_id' => $assignment->id,
                'disk_path' => 'certificates/'.$assignment->id.'-'.$lesson->id.'.pdf',
            ]);
        }

        PathCertificate::factory()->create([
            'company_id' => $company->id,
            'assignment_id' => $assignment->id,
            'user_id' => $employee->id,
            'learning_path_id' => $path->id,
            'signed_name' => $employee->name,
        ]);

        return [$path, $firstLesson, $secondLesson, $assignment];
    }

    private function scormSession(Company $company, Assignment $assignment, LearningPath $path, Lesson $lesson, User $employee): void
    {
        ScormSession::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'assignment_id' => $assignment->id,
            'learning_path_id' => $path->id,
            'lesson_id' => $lesson->id,
            'user_id' => $employee->id,
            'cmi' => ['cmi.core.lesson_status' => 'completed'],
            'lesson_status' => 'completed',
        ]);
    }

    private function membership(Company $company, User $user): Membership
    {
        return Membership::query()
            ->withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('user_id', $user->id)
            ->firstOrFail();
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

<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\LearningPath;
use App\Models\LearningPathLesson;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Membership;
use App\Models\PathCertificate;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PersonAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_admin_can_edit_an_employee_and_open_their_training(): void
    {
        [$company, $admin, $employee, $membership] = $this->companyWithEmployee();

        $this->actingAs($admin)
            ->get(route('companies.people.show', [$company, $membership]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/person')
                ->where('canEdit', true)
                ->where('canSetPassword', true)
                ->where('canSendPasswordReset', true)
                ->where('canRemove', true)
                ->where('assignments', [])
                ->where('canAssign', true)
                ->has('enrolPaths'));

        $this->actingAs($admin)
            ->from(route('companies.people.show', [$company, $membership]))
            ->post(route('companies.people.update', [$company, $membership]), [
                'name' => 'Pat Lee',
                'mobile' => '4165550199',
            ])
            ->assertRedirect(route('companies.people.show', [$company, $membership]))
            ->assertSessionHas('personNotice', 'Person saved.');

        $this->assertSame('Pat Lee', $employee->fresh()->name);
        $this->assertSame('4165550199', $membership->fresh()->mobile);
        $this->assertDatabaseHas('audit_logs', [
            'company_id' => $company->id,
            'user_id' => $employee->id,
            'changed_by' => $admin->id,
            'action' => AuditLog::ACTION_PERSON_UPDATED,
        ]);
    }

    public function test_company_admin_can_enrol_a_person_and_enrol_them_again_after_the_path_is_done(): void
    {
        [$company, $admin, $employee, $membership] = $this->companyWithEmployee();
        $path = LearningPath::factory()->create([
            'company_id' => $company->id,
            'title' => 'Site induction',
        ]);
        $lesson = Lesson::factory()->create([
            'company_id' => $company->id,
            'title' => 'Site rules',
            'type' => Lesson::TYPE_TEXT,
        ]);
        LearningPathLesson::factory()->create([
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'lesson_id' => $lesson->id,
            'position' => 1,
        ]);

        $this->actingAs($admin)
            ->from(route('companies.people.show', [$company, $membership]))
            ->post(route('companies.people.assignments.store', [$company, $membership]), [
                'learning_path_id' => $path->id,
            ])
            ->assertRedirect(route('companies.people.show', [$company, $membership]))
            ->assertSessionHas('personNotice', 'Site induction is assigned to '.$employee->name.'.');

        $first = Assignment::query()
            ->where('learning_path_id', $path->id)
            ->where('user_id', $employee->id)
            ->firstOrFail();
        $this->assertSame(1, $first->repeat_number);

        $this->actingAs($admin)
            ->post(route('companies.people.assignments.store', [$company, $membership]), [
                'learning_path_id' => $path->id,
            ])
            ->assertSessionHasErrors('learning_path_id');

        LessonProgress::factory()->create([
            'company_id' => $company->id,
            'assignment_id' => $first->id,
            'learning_path_id' => $path->id,
            'lesson_id' => $lesson->id,
            'user_id' => $employee->id,
            'status' => LessonProgress::STATUS_COMPLETED,
        ]);
        PathCertificate::factory()->create([
            'company_id' => $company->id,
            'assignment_id' => $first->id,
            'user_id' => $employee->id,
            'learning_path_id' => $path->id,
        ]);

        $this->actingAs($admin)
            ->get(route('companies.people.show', [$company, $membership]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('enrolPaths.0.id', $path->id)
                ->where('enrolPaths.0.again', true)
                ->where('assignments.0.status', 'Done'));

        $this->actingAs($admin)
            ->post(route('companies.people.assignments.store', [$company, $membership]), [
                'learning_path_id' => $path->id,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('assignments', [
            'learning_path_id' => $path->id,
            'user_id' => $employee->id,
            'repeat_number' => 2,
        ]);
        $this->assertDatabaseHas('path_certificates', [
            'assignment_id' => $first->id,
        ]);

        $this->actingAs($employee)
            ->get(route('companies.show', $company))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('assignedPaths.0.title', 'Site induction retake')
                ->where('assignedPaths.0.status', 'Not started')
                ->where('assignedPaths.0.done', 0));

        $this->actingAs($employee)
            ->post(route('companies.people.assignments.store', [$company, $membership]), [
                'learning_path_id' => $path->id,
            ])
            ->assertForbidden();
    }

    public function test_company_admin_can_set_a_password_or_send_a_reset_email(): void
    {
        Notification::fake();
        [$company, $admin, $employee, $membership] = $this->companyWithEmployee();

        $this->actingAs($admin)
            ->from(route('companies.people.show', [$company, $membership]))
            ->post(route('companies.people.password', [$company, $membership]), [
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ])
            ->assertRedirect(route('companies.people.show', [$company, $membership]));

        $this->assertTrue(Hash::check('new-password', $employee->fresh()->password));

        $this->actingAs($admin)
            ->from(route('companies.people.show', [$company, $membership]))
            ->post(route('companies.people.password-reset', [$company, $membership]))
            ->assertRedirect(route('companies.people.show', [$company, $membership]));

        Notification::assertSentTo($employee, ResetPassword::class);
        $this->assertDatabaseHas('audit_logs', [
            'action' => AuditLog::ACTION_PASSWORD_SET,
            'user_id' => $employee->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => AuditLog::ACTION_PASSWORD_RESET_SENT,
            'user_id' => $employee->id,
        ]);
    }

    public function test_archive_keeps_records_and_remove_is_only_for_people_without_records(): void
    {
        [$company, $admin, $employee, $membership] = $this->companyWithEmployee();
        $path = LearningPath::factory()->create(['company_id' => $company->id]);
        Assignment::factory()->create([
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'user_id' => $employee->id,
            'assigned_by' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->from(route('companies.people.show', [$company, $membership]))
            ->post(route('companies.people.remove', [$company, $membership]))
            ->assertRedirect(route('companies.people.show', [$company, $membership]))
            ->assertSessionHas('personNotice');

        $this->assertDatabaseHas('memberships', ['id' => $membership->id]);

        $this->actingAs($admin)
            ->post(route('companies.people.archive', [$company, $membership]))
            ->assertRedirect(route('companies.people.index', $company));

        $this->assertFalse($membership->fresh()->is_active);
        $this->assertDatabaseHas('assignments', [
            'company_id' => $company->id,
            'user_id' => $employee->id,
        ]);

        $this->actingAs($admin)
            ->from(route('companies.people.show', [$company, $membership]))
            ->post(route('companies.people.restore', [$company, $membership]))
            ->assertRedirect(route('companies.people.show', [$company, $membership]));

        $this->assertTrue($membership->fresh()->is_active);
    }

    public function test_company_admin_can_remove_an_employee_with_no_training_records(): void
    {
        [$company, $admin, $employee, $membership] = $this->companyWithEmployee();

        $this->actingAs($admin)
            ->post(route('companies.people.remove', [$company, $membership]))
            ->assertRedirect(route('companies.people.index', $company));

        $this->assertDatabaseMissing('memberships', ['id' => $membership->id]);
        $this->assertDatabaseHas('users', ['id' => $employee->id]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => AuditLog::ACTION_PERSON_REMOVED,
            'user_id' => $employee->id,
        ]);
    }

    public function test_a_company_admin_cannot_manage_another_admin_or_themselves(): void
    {
        [$company, $admin] = $this->companyWithEmployee();
        $otherAdmin = User::factory()->create();
        $otherMembership = Membership::factory()->admin()->create([
            'company_id' => $company->id,
            'user_id' => $otherAdmin->id,
        ]);
        $ownMembership = Membership::query()
            ->withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('user_id', $admin->id)
            ->firstOrFail();

        $this->actingAs($admin)
            ->post(route('companies.people.archive', [$company, $otherMembership]))
            ->assertForbidden();

        $this->actingAs($admin)
            ->post(route('companies.people.archive', [$company, $ownMembership]))
            ->assertForbidden();

        $this->assertTrue($otherMembership->fresh()->is_active);
        $this->assertTrue($ownMembership->fresh()->is_active);
    }

    /**
     * @return array{0: Company, 1: User, 2: User, 3: Membership}
     */
    private function companyWithEmployee(): array
    {
        $company = Company::factory()->create([
            'name' => 'Northline Safety',
            'subdomain' => 'northline',
        ]);
        $admin = User::factory()->create(['email' => 'admin@example.com']);
        $employee = User::factory()->create(['email' => 'employee@example.com']);

        Membership::factory()->admin()->create([
            'company_id' => $company->id,
            'user_id' => $admin->id,
        ]);
        $membership = Membership::factory()->create([
            'company_id' => $company->id,
            'user_id' => $employee->id,
        ]);

        return [$company, $admin, $employee, $membership];
    }
}

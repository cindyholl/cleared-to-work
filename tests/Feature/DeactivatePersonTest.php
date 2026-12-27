<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Certificate;
use App\Models\Company;
use App\Models\LearningPath;
use App\Models\LearningPathLesson;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Membership;
use App\Models\PathCertificate;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DeactivatePersonTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_admin_can_deactivate_an_employee_and_keep_the_records(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        $membership = $this->membership($abate, $employee);
        [$path, $lesson] = $this->assignedCompletedPath($abate, $abateAdmin, $employee);

        $this->actingAs($abateAdmin)
            ->from(route('companies.people.show', [$abate, $membership]))
            ->post(route('companies.people.deactivate', [$abate, $membership]))
            ->assertRedirect(route('companies.people.show', [$abate, $membership]));

        $this->assertFalse($membership->fresh()->is_active);
        $this->assertDatabaseHas('assignments', [
            'learning_path_id' => $path->id,
            'user_id' => $employee->id,
        ]);
        $this->assertDatabaseHas('lesson_progress', [
            'user_id' => $employee->id,
            'lesson_id' => $lesson->id,
            'status' => LessonProgress::STATUS_COMPLETED,
        ]);
        $this->assertDatabaseHas('users', ['email' => 'abate-employee@example.com']);

        $this->actingAs($abateAdmin)
            ->get(route('companies.records.index', $abate))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('rows.0.email', 'abate-employee@example.com')
                ->where('rows.0.finished', true));

        $this->actingAs($employee)
            ->get(route('companies.show', $abate))
            ->assertNotFound();
    }

    public function test_company_admin_can_reactivate_an_employee(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        $membership = $this->membership($abate, $employee);
        $membership->forceFill(['is_active' => false])->save();

        $this->actingAs($abateAdmin)
            ->post(route('companies.people.reactivate', [$abate, $membership]))
            ->assertRedirect();

        $this->assertTrue($membership->fresh()->is_active);

        $this->actingAs($employee)
            ->get(route('companies.show', $abate))
            ->assertOk();
    }

    public function test_deactivating_someone_in_one_company_leaves_the_other_company_alone(): void
    {
        [$abate, $harbour, $abateAdmin] = $this->twoCompanies();
        $dual = User::factory()->create(['email' => 'dual@example.com']);
        $abateMembership = Membership::factory()->create([
            'company_id' => $abate->id,
            'user_id' => $dual->id,
        ]);
        Membership::factory()->create([
            'company_id' => $harbour->id,
            'user_id' => $dual->id,
        ]);

        $this->actingAs($abateAdmin)
            ->post(route('companies.people.deactivate', [$abate, $abateMembership]))
            ->assertRedirect();

        $this->actingAs($dual)->get(route('companies.show', $abate))->assertNotFound();
        $this->actingAs($dual)->get(route('companies.show', $harbour))->assertOk();
    }

    public function test_employee_cannot_deactivate_a_coworker(): void
    {
        [$abate] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        $admin = User::query()->where('email', 'abate-admin@example.com')->firstOrFail();
        $adminMembership = $this->membership($abate, $admin);

        $this->actingAs($employee)
            ->post(route('companies.people.deactivate', [$abate, $adminMembership]))
            ->assertForbidden();

        $this->assertTrue($adminMembership->fresh()->is_active);
    }

    public function test_one_company_cannot_deactivate_another_companys_person(): void
    {
        [$abate, $harbour, $abateAdmin] = $this->twoCompanies();
        $harbourEmployee = User::query()->where('email', 'harbour-employee@example.com')->firstOrFail();
        $harbourMembership = $this->membership($harbour, $harbourEmployee);

        $this->actingAs($abateAdmin)
            ->post(route('companies.people.deactivate', [$harbour, $harbourMembership]))
            ->assertNotFound();

        $this->assertTrue($harbourMembership->fresh()->is_active);
    }

    public function test_company_admin_cannot_deactivate_themselves_or_another_admin(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();
        $adminMembership = $this->membership($abate, $abateAdmin);
        $otherAdmin = User::factory()->create(['email' => 'second-admin@example.com']);
        $otherAdminMembership = Membership::factory()->admin()->create([
            'company_id' => $abate->id,
            'user_id' => $otherAdmin->id,
        ]);

        $this->actingAs($abateAdmin)
            ->post(route('companies.people.deactivate', [$abate, $adminMembership]))
            ->assertForbidden();

        $this->actingAs($abateAdmin)
            ->post(route('companies.people.deactivate', [$abate, $otherAdminMembership]))
            ->assertForbidden();

        $this->assertTrue($adminMembership->fresh()->is_active);
        $this->assertTrue($otherAdminMembership->fresh()->is_active);
    }

    public function test_deleting_a_user_cannot_wipe_training_records(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        $this->assignedCompletedPath($abate, $abateAdmin, $employee);

        try {
            $employee->delete();
            $this->fail('Deleting a person with training records should be refused.');
        } catch (QueryException) {
            $this->assertDatabaseHas('users', ['email' => 'abate-employee@example.com']);
            $this->assertDatabaseHas('lesson_progress', ['user_id' => $employee->id]);
        }
    }

    /**
     * @return array{0: LearningPath, 1: Lesson}
     */
    private function assignedCompletedPath(Company $company, User $admin, User $employee): array
    {
        $lesson = Lesson::factory()->create([
            'company_id' => $company->id,
            'title' => 'Site rules',
        ]);
        $path = LearningPath::factory()->create([
            'company_id' => $company->id,
            'title' => 'New worker path',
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
        ]);
        PathCertificate::factory()->create([
            'company_id' => $company->id,
            'assignment_id' => $assignment->id,
            'user_id' => $employee->id,
            'learning_path_id' => $path->id,
            'signed_name' => $employee->name,
        ]);

        return [$path, $lesson];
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

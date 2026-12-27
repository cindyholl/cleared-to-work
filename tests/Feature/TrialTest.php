<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\LearningPath;
use App\Models\LearningPathLesson;
use App\Models\Lesson;
use App\Models\Membership;
use App\Models\User;
use App\Support\CompanyBilling;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TrialTest extends TestCase
{
    use RefreshDatabase;

    public function test_trial_company_can_invite_and_assign_without_a_paid_seat(): void
    {
        [$company, $admin, $employee] = $this->trialCompany();
        $path = $this->pathWithLesson($company);

        $this->actingAs($admin)
            ->post(route('companies.invitations.store', $company), [
                'name' => 'New Hire',
                'email' => 'new-hire@example.com',
                'role' => Membership::ROLE_EMPLOYEE,
            ])
            ->assertRedirect();

        $this->actingAs($admin)
            ->post(route('companies.paths.assignments.store', [$company, $path]), [
                'user_id' => $employee->id,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('invitations', [
            'company_id' => $company->id,
            'email' => 'new-hire@example.com',
        ]);
        $this->assertDatabaseHas('assignments', [
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'user_id' => $employee->id,
        ]);
    }

    public function test_trial_company_cannot_upload_scorm(): void
    {
        Storage::fake('local');
        [$company, $admin] = $this->trialCompany();

        $this->actingAs($admin)
            ->from(route('companies.lessons.index', $company))
            ->post(route('companies.lessons.store', $company), [
                'title' => 'WHMIS package',
                'type' => Lesson::TYPE_SCORM,
                'package' => UploadedFile::fake()->create('course.zip', 20, 'application/zip'),
            ])
            ->assertRedirect(route('companies.lessons.index', $company))
            ->assertSessionHasErrors('type');

        $this->assertDatabaseMissing('lessons', [
            'company_id' => $company->id,
            'title' => 'WHMIS package',
        ]);

        $this->actingAs($admin)
            ->get(route('companies.lessons.index', $company))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/lessons/index')
                ->where('canUploadScorm', false));
    }

    public function test_ended_trial_keeps_records_and_blocks_new_invites_and_assignments(): void
    {
        [$company, $admin, $employee] = $this->trialCompany();
        $path = $this->pathWithLesson($company);
        $company->forceFill([
            'trial_ends_at' => now()->subMinute(),
        ])->save();

        $this->actingAs($admin)
            ->from(route('companies.people.index', $company))
            ->post(route('companies.invitations.store', $company), [
                'name' => 'New Hire',
                'email' => 'new-hire@example.com',
                'role' => Membership::ROLE_EMPLOYEE,
            ])
            ->assertSessionHasErrors('role');

        $this->actingAs($admin)
            ->from(route('companies.paths.show', [$company, $path]))
            ->post(route('companies.paths.assignments.store', [$company, $path]), [
                'user_id' => $employee->id,
            ])
            ->assertSessionHasErrors('user_id');

        $this->actingAs($admin)
            ->get(route('companies.records.index', $company))
            ->assertOk();

        $this->actingAs($admin)
            ->get(route('companies.subscription.show', $company))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/subscription')
                ->where('billing.billing_status', 'trial_ended'));

        $this->assertSame(Company::BILLING_TRIAL_ENDED, $company->fresh()->billing_status);
        $this->assertFalse(CompanyBilling::canUsePrefilledPath($company->fresh()));
    }

    public function test_upgrading_during_trial_unlocks_scorm(): void
    {
        [$company] = $this->trialCompany();

        CompanyBilling::markYearlyPaid($company);

        $this->assertSame(Company::BILLING_CURRENT, $company->fresh()->billing_status);
        $this->assertTrue(CompanyBilling::canUploadScorm($company->fresh()));
        $this->assertTrue(CompanyBilling::canUsePrefilledPath($company->fresh()));
    }

    /**
     * @return array{0: Company, 1: User, 2: User}
     */
    private function trialCompany(): array
    {
        $company = Company::factory()->create([
            'name' => 'Trial Safety',
            'subdomain' => 'trial-safety',
            'billing_status' => Company::BILLING_TRIAL,
            'trial_ends_at' => now()->addDays(Company::TRIAL_DAYS),
            'paid_seats' => 0,
        ]);
        $admin = User::factory()->create(['email' => 'trial-admin@example.com']);
        $employee = User::factory()->create(['email' => 'trial-employee@example.com']);

        Membership::factory()->admin()->create([
            'company_id' => $company->id,
            'user_id' => $admin->id,
        ]);
        Membership::factory()->create([
            'company_id' => $company->id,
            'user_id' => $employee->id,
        ]);

        return [$company, $admin, $employee];
    }

    private function pathWithLesson(Company $company): LearningPath
    {
        $path = LearningPath::factory()->create([
            'company_id' => $company->id,
            'title' => 'New worker path',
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

        return $path;
    }
}

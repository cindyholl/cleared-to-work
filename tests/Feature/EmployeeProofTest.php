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

class EmployeeProofTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_can_download_their_own_proof(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        $coworker = User::factory()->create([
            'name' => 'Casey Nguyen',
            'email' => 'casey@example.com',
        ]);
        Membership::factory()->create([
            'company_id' => $abate->id,
            'user_id' => $coworker->id,
        ]);
        [$path, $text, $video, $link] = $this->assignedPath($abate, $abateAdmin, $employee);
        $this->assignedPath($abate, $abateAdmin, $coworker, $path);

        $this->actingAs($employee)
            ->post(route('companies.lessons.complete', [$abate, $text]))
            ->assertRedirect();
        $this->actingAs($employee)
            ->post(route('companies.lessons.complete', [$abate, $video]))
            ->assertRedirect();
        $this->actingAs($employee)
            ->post(route('companies.lessons.complete', [$abate, $link]))
            ->assertRedirect();

        $completedAt = LessonProgress::query()
            ->withoutGlobalScopes()
            ->where('user_id', $employee->id)
            ->where('lesson_id', $text->id)
            ->firstOrFail()
            ->completed_at
            ?->timezone(config('app.timezone'))
            ->format('j M Y H:i');

        $path->forceFill(['terms_html' => '<p>Path terms for this test.</p>'])->save();

        $this->actingAs($employee)
            ->get(route('companies.show', $abate))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/show')
                ->where('canDownloadProof', false));

        $this->actingAs($employee)
            ->post(route('companies.paths.sign.store', [$abate, $path]), [
                'signed_name' => 'Abate Employee',
            ])
            ->assertRedirect();

        $this->actingAs($employee)
            ->get(route('companies.show', $abate))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/show')
                ->where('canDownloadProof', true));

        $this->actingAs($employee)
            ->get(route('companies.paths.show', [$abate, $path]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('progress.status', 'Done'));

        $proof = $this->actingAs($employee)
            ->get(route('companies.records.proof', $abate));

        $proof->assertOk();
        $proof->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $csv = $proof->streamedContent();

        $this->assertStringContainsString('Name', $csv);
        $this->assertStringContainsString('Learning path', $csv);
        $this->assertStringContainsString('Lesson', $csv);
        $this->assertStringContainsString('Completion date', $csv);
        $this->assertStringContainsString('Abate Employee', $csv);
        $this->assertStringContainsString('New worker path', $csv);
        $this->assertStringContainsString('Site rules', $csv);
        $this->assertStringContainsString('Ladder video', $csv);
        $this->assertStringContainsString('WHMIS course', $csv);
        $this->assertStringContainsString((string) $completedAt, $csv);
        $this->assertStringNotContainsString('Casey Nguyen', $csv);
        $this->assertStringNotContainsString('casey@example.com', $csv);
        $this->assertStringNotContainsString('Harbour', $csv);

        $this->actingAs($employee)
            ->get(route('companies.records.index', $abate))
            ->assertNotFound();

        $this->actingAs($employee)
            ->get(route('companies.records.export', $abate))
            ->assertNotFound();
    }

    public function test_company_admin_can_still_export_company_records(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        $this->assignedPath($abate, $abateAdmin, $employee);

        $this->actingAs($employee)
            ->get(route('companies.show', $abate))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canDownloadProof', false));

        $this->actingAs($employee)
            ->get(route('companies.records.proof', $abate))
            ->assertNotFound();

        $export = $this->actingAs($abateAdmin)
            ->get(route('companies.records.export', $abate));

        $export->assertOk();
        $csv = $export->streamedContent();
        $this->assertStringContainsString('Abate Employee', $csv);
        $this->assertStringContainsString('WHMIS course', $csv);
        $this->assertStringNotContainsString('Harbour', $csv);
    }

    public function test_one_company_cannot_download_another_companys_proof(): void
    {
        [$abate, $harbour, $abateAdmin] = $this->twoCompanies();
        $abateEmployee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        $harbourAdmin = User::query()->where('email', 'harbour-admin@example.com')->firstOrFail();
        $harbourEmployee = User::query()->where('email', 'harbour-employee@example.com')->firstOrFail();
        $this->assignedPath($abate, $abateAdmin, $abateEmployee);

        $harbourLesson = Lesson::factory()->create([
            'company_id' => $harbour->id,
            'title' => 'Harbour rules',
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
        Assignment::factory()->create([
            'company_id' => $harbour->id,
            'learning_path_id' => $harbourPath->id,
            'user_id' => $harbourEmployee->id,
            'assigned_by' => $harbourAdmin->id,
        ]);

        $this->actingAs($harbourEmployee)
            ->get(route('companies.records.proof', $abate))
            ->assertNotFound();

        $this->actingAs($harbourAdmin)
            ->get(route('companies.records.proof', $abate))
            ->assertNotFound();

        $this->actingAs($harbourEmployee)
            ->post(route('companies.lessons.complete', [$harbour, $harbourLesson]))
            ->assertRedirect();

        $harbourPath->forceFill(['terms_html' => '<p>Path terms for this test.</p>'])->save();
        $this->actingAs($harbourEmployee)
            ->post(route('companies.paths.sign.store', [$harbour, $harbourPath]), [
                'signed_name' => 'Harbour Employee',
            ])
            ->assertRedirect();

        $harbourProof = $this->actingAs($harbourEmployee)
            ->get(route('companies.records.proof', $harbour));
        $harbourProof->assertOk();
        $csv = $harbourProof->streamedContent();
        $this->assertStringContainsString('Harbour Employee', $csv);
        $this->assertStringContainsString('Harbour path', $csv);
        $this->assertStringContainsString('Harbour rules', $csv);
        $this->assertStringNotContainsString('Abate Employee', $csv);
        $this->assertStringNotContainsString('New worker path', $csv);
        $this->assertStringNotContainsString('WHMIS course', $csv);
    }

    public function test_dual_member_proof_stays_with_the_company(): void
    {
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
        [$abatePath, $text, $video, $link] = $this->assignedPath($abate, $abateAdmin, $dual);

        $harbourLesson = Lesson::factory()->create([
            'company_id' => $harbour->id,
            'title' => 'Harbour rules',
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
        Assignment::factory()->create([
            'company_id' => $harbour->id,
            'learning_path_id' => $harbourPath->id,
            'user_id' => $dual->id,
            'assigned_by' => $harbourAdmin->id,
        ]);

        $this->actingAs($dual)
            ->post(route('companies.lessons.complete', [$abate, $text]))
            ->assertRedirect();
        $this->actingAs($dual)
            ->post(route('companies.lessons.complete', [$abate, $video]))
            ->assertRedirect();
        $this->actingAs($dual)
            ->post(route('companies.lessons.complete', [$abate, $link]))
            ->assertRedirect();
        $this->actingAs($dual)
            ->post(route('companies.lessons.complete', [$harbour, $harbourLesson]))
            ->assertRedirect();

        $abatePath->forceFill(['terms_html' => '<p>Path terms for this test.</p>'])->save();
        $harbourPath->forceFill(['terms_html' => '<p>Path terms for this test.</p>'])->save();
        $this->actingAs($dual)
            ->post(route('companies.paths.sign.store', [$abate, $abatePath]), [
                'signed_name' => 'Dual Member',
            ])
            ->assertRedirect();
        $this->actingAs($dual)
            ->post(route('companies.paths.sign.store', [$harbour, $harbourPath]), [
                'signed_name' => 'Dual Member',
            ])
            ->assertRedirect();

        $abateProof = $this->actingAs($dual)
            ->get(route('companies.records.proof', $abate));
        $abateProof->assertOk();
        $abateCsv = $abateProof->streamedContent();
        $this->assertStringContainsString('Dual Member', $abateCsv);
        $this->assertStringContainsString('New worker path', $abateCsv);
        $this->assertStringNotContainsString('Harbour path', $abateCsv);
        $this->assertStringNotContainsString('Harbour rules', $abateCsv);

        $harbourProof = $this->actingAs($dual)
            ->get(route('companies.records.proof', $harbour));
        $harbourProof->assertOk();
        $harbourCsv = $harbourProof->streamedContent();
        $this->assertStringContainsString('Harbour path', $harbourCsv);
        $this->assertStringNotContainsString('New worker path', $harbourCsv);
        $this->assertStringNotContainsString('WHMIS course', $harbourCsv);
    }

    /**
     * @return array{0: LearningPath, 1: Lesson, 2: Lesson, 3: Lesson}
     */
    private function assignedPath(Company $company, User $admin, User $employee, ?LearningPath $path = null): array
    {
        if ($path === null) {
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
        } else {
            $path->load('pathLessons.lesson');
            $lessons = $path->pathLessons->map->lesson->values();
            $text = $lessons[0];
            $video = $lessons[1];
            $link = $lessons[2];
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

<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Company;
use App\Models\LearningPath;
use App\Models\LearningPathLesson;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Membership;
use App\Models\PathCertificate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use ZipArchive;

class PathCertificateTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_save_path_terms_and_employee_cannot(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        [$path] = $this->assignedPath($abate, $abateAdmin, $employee);

        $this->actingAs($abateAdmin)
            ->from(route('companies.paths.show', [$abate, $path]))
            ->post(route('companies.paths.terms.update', [$abate, $path]), [
                'terms_html' => '<p>Path terms for this test.</p><script>alert(1)</script>',
            ])
            ->assertRedirect(route('companies.paths.show', [$abate, $path]));

        $path->refresh();
        $this->assertSame('<p>Path terms for this test.</p>', $path->terms_html);

        $this->actingAs($employee)
            ->post(route('companies.paths.terms.update', [$abate, $path]), [
                'terms_html' => '<p>Changed by employee.</p>',
            ])
            ->assertForbidden();
    }

    public function test_a_finished_starter_path_is_done_after_the_lessons_are_signed(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        $policy = Lesson::factory()->create([
            'company_id' => $abate->id,
            'title' => 'Our Policies & Procedures',
            'type' => Lesson::TYPE_POLICY,
            'body' => 'Follow the site rules.',
        ]);
        $path = LearningPath::factory()->create([
            'company_id' => $abate->id,
            'title' => 'Ontario Starter Path',
            'is_starter' => true,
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
            ->get(route('companies.paths.show', [$abate, $path]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('progress.status', 'Done')
                ->where('progress.percent', 100)
                ->where('path.has_terms', false));

        $this->actingAs($employee)
            ->get(route('companies.paths.sign', [$abate, $path]))
            ->assertNotFound();
    }

    public function test_learner_cannot_sign_before_lessons_are_done_or_when_terms_are_missing(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        [$path, $text] = $this->assignedPath($abate, $abateAdmin, $employee);

        $this->actingAs($employee)
            ->get(route('companies.paths.sign', [$abate, $path]))
            ->assertNotFound();

        foreach ([$text] as $lesson) {
            $this->actingAs($employee)
                ->post(route('companies.lessons.complete', [$abate, $lesson]))
                ->assertRedirect();
        }

        $this->actingAs($employee)
            ->post(route('companies.lessons.complete', [$abate, Lesson::query()->where('title', 'Ladder video')->firstOrFail()]))
            ->assertRedirect();
        $this->actingAs($employee)
            ->post(route('companies.lessons.complete', [$abate, Lesson::query()->where('title', 'WHMIS course')->firstOrFail()]))
            ->assertRedirect();

        $this->actingAs($employee)
            ->get(route('companies.paths.show', [$abate, $path]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('progress.status', 'Ready to sign')
                ->where('path.has_terms', false));

        $this->actingAs($employee)
            ->get(route('companies.paths.sign', [$abate, $path]))
            ->assertNotFound();
    }

    public function test_learner_can_sign_and_open_the_certificate(): void
    {
        [$abate, $harbour, $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        $harbourAdmin = User::query()->where('email', 'harbour-admin@example.com')->firstOrFail();
        [$path, $text, $video, $link] = $this->assignedPath($abate, $abateAdmin, $employee);
        $path->forceFill(['terms_html' => '<p>Path terms for this test.</p>'])->save();

        foreach ([$text, $video, $link] as $lesson) {
            $this->actingAs($employee)
                ->post(route('companies.lessons.complete', [$abate, $lesson]))
                ->assertRedirect();
        }

        $this->actingAs($employee)
            ->from(route('companies.paths.sign', [$abate, $path]))
            ->post(route('companies.paths.sign.store', [$abate, $path]), [
                'signed_name' => 'Someone Else',
            ])
            ->assertRedirect(route('companies.paths.sign', [$abate, $path]))
            ->assertSessionHasErrors('signed_name');

        $this->actingAs($employee)
            ->post(route('companies.paths.sign.store', [$abate, $path]), [
                'signed_name' => 'Abate Employee',
            ])
            ->assertRedirect();

        $certificate = PathCertificate::query()->withoutGlobalScopes()->firstOrFail();
        $this->assertSame($abate->id, $certificate->company_id);
        $this->assertSame('Abate Employee', $certificate->signed_name);
        $this->assertSame('<p>Path terms for this test.</p>', $certificate->terms_html);

        $this->actingAs($employee)
            ->get(route('companies.paths.show', [$abate, $path]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('progress.status', 'Done')
                ->where('pathCertificateId', $certificate->id));

        $this->actingAs($employee)
            ->get(route('companies.path-certificates.show', [$abate, $certificate]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/path-certificates/show')
                ->where('certificate.signed_name', 'Abate Employee')
                ->where('certificate.path', 'New worker path'));

        $this->actingAs($abateAdmin)
            ->get(route('companies.path-certificates.show', [$abate, $certificate]))
            ->assertOk();

        $this->actingAs($harbourAdmin)
            ->get(route('companies.path-certificates.show', [$abate, $certificate]))
            ->assertNotFound();

        $this->actingAs($harbourAdmin)
            ->get(route('companies.path-certificates.show', [$harbour, $certificate]))
            ->assertNotFound();

        $path->forceFill(['terms_html' => '<p>Updated terms.</p>'])->save();
        $certificate->refresh();
        $this->assertSame('<p>Path terms for this test.</p>', $certificate->terms_html);

        $zipResponse = $this->actingAs($abateAdmin)
            ->get(route('companies.records.certificates', $abate));
        $zipResponse->assertOk();
        $zipResponse->assertDownload('abate-certificates.zip');

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($zipResponse->getFile()->getPathname()) === true);
        $this->assertNotFalse($zip->locateName('Abate-Employee/New-worker-path-certificate.html'));
        $zip->close();
    }

    public function test_adding_a_lesson_clears_a_signed_certificate(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        [$path, $text, $video, $link] = $this->assignedPath($abate, $abateAdmin, $employee);
        $path->forceFill(['terms_html' => '<p>Path terms for this test.</p>'])->save();

        foreach ([$text, $video, $link] as $lesson) {
            $this->actingAs($employee)
                ->post(route('companies.lessons.complete', [$abate, $lesson]))
                ->assertRedirect();
        }

        $this->actingAs($employee)
            ->post(route('companies.paths.sign.store', [$abate, $path]), [
                'signed_name' => 'Abate Employee',
            ])
            ->assertRedirect();

        $extra = Lesson::factory()->create([
            'company_id' => $abate->id,
            'title' => 'Extra lesson',
        ]);

        $this->actingAs($abateAdmin)
            ->post(route('companies.paths.lessons.store', [$abate, $path]), [
                'lesson_id' => $extra->id,
            ])
            ->assertRedirect();

        $this->assertSame(0, PathCertificate::query()->withoutGlobalScopes()->count());

        $this->actingAs($employee)
            ->get(route('companies.paths.show', [$abate, $path]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('progress.status', 'In progress'));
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

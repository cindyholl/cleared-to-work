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
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RecordsAndCertificatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_see_who_has_finished_and_export_records(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        [$path, $text, $video, $link] = $this->assignedPath($abate, $abateAdmin, $employee);

        $this->actingAs($abateAdmin)
            ->get(route('companies.records.index', $abate))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/records/index')
                ->has('rows', 1)
                ->where('rows.0.email', 'abate-employee@example.com')
                ->where('rows.0.path', 'New worker path')
                ->where('rows.0.progress', '0 of 3 done')
                ->where('rows.0.finished', false)
                ->where('rows.0.status', 'Not started'));

        foreach ([$text, $video, $link] as $lesson) {
            $this->actingAs($employee)
                ->post(route('companies.lessons.complete', [$abate, $lesson]))
                ->assertRedirect();
        }

        $this->actingAs($abateAdmin)
            ->get(route('companies.records.index', $abate))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('rows.0.progress', '3 of 3 done')
                ->where('rows.0.finished', false)
                ->where('rows.0.status', 'Ready to sign'));

        $path->forceFill(['terms_html' => '<p>Path terms for this test.</p>'])->save();

        $this->actingAs($employee)
            ->post(route('companies.paths.sign.store', [$abate, $path]), [
                'signed_name' => 'Abate Employee',
            ])
            ->assertRedirect();

        $this->actingAs($abateAdmin)
            ->get(route('companies.records.index', $abate))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('rows.0.progress', '3 of 3 done')
                ->where('rows.0.finished', true)
                ->where('rows.0.status', 'Done')
                ->where('rows.0.signed_name', 'Abate Employee'));

        $this->actingAs($abateAdmin)
            ->get(route('companies.paths.show', [$abate, $path]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('assignments.0.finished', true)
                ->where('assignments.0.progress', '3 of 3 done'));

        $export = $this->actingAs($abateAdmin)
            ->get(route('companies.records.export', $abate));

        $export->assertOk();
        $export->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $csv = $export->streamedContent();
        $this->assertStringContainsString('Abate Employee', $csv);
        $this->assertStringContainsString('WHMIS course', $csv);
        $this->assertStringContainsString('Confirmed by the employee', $csv);
        $this->assertStringContainsString('Assignment ID', $csv);
        $this->assertStringContainsString('Score', $csv);
        $this->assertStringContainsString('Path certificate ID', $csv);
        $this->assertStringContainsString('Signed name', $csv);
        $this->assertStringNotContainsString('Harbour', $csv);

        $zip = $this->actingAs($abateAdmin)
            ->get(route('companies.records.certificates', $abate));
        $zip->assertOk();
        $zip->assertDownload('abate-certificates.zip');
    }

    public function test_employee_can_upload_a_certificate_on_a_link_lesson(): void
    {
        Storage::fake('local');

        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        [, $text, $video, $link] = $this->assignedPath($abate, $abateAdmin, $employee);

        $this->actingAs($employee)
            ->post(route('companies.lessons.complete', [$abate, $text]))
            ->assertRedirect();
        $this->actingAs($employee)
            ->post(route('companies.lessons.complete', [$abate, $video]))
            ->assertRedirect();

        $this->actingAs($employee)
            ->get(route('companies.lessons.show', [$abate, $link]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canUploadCertificate', true)
                ->where('certificate', null));

        $this->actingAs($employee)
            ->from(route('companies.lessons.show', [$abate, $link]))
            ->post(route('companies.lessons.certificate.store', [$abate, $link]), [
                'certificate' => UploadedFile::fake()->create('whmis.pdf', 120, 'application/pdf'),
                'expires_on' => '2029-12-24',
            ])
            ->assertRedirect(route('companies.lessons.show', [$abate, $link]));

        $certificate = Certificate::query()->withoutGlobalScopes()->firstOrFail();

        $this->assertSame($abate->id, $certificate->company_id);
        $this->assertSame($employee->id, $certificate->user_id);
        $this->assertSame($link->id, $certificate->lesson_id);
        $this->assertSame('whmis.pdf', $certificate->original_name);
        Storage::disk('local')->assertExists($certificate->disk_path);

        $this->actingAs($employee)
            ->get(route('companies.certificates.show', [$abate, $certificate]))
            ->assertOk()
            ->assertDownload('whmis.pdf');

        $this->actingAs($abateAdmin)
            ->get(route('companies.certificates.show', [$abate, $certificate]))
            ->assertOk();
    }

    public function test_certificate_upload_rejects_the_wrong_file_type(): void
    {
        Storage::fake('local');

        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        [, $text, $video, $link] = $this->assignedPath($abate, $abateAdmin, $employee);

        $this->actingAs($employee)
            ->post(route('companies.lessons.complete', [$abate, $text]))
            ->assertRedirect();
        $this->actingAs($employee)
            ->post(route('companies.lessons.complete', [$abate, $video]))
            ->assertRedirect();

        $this->actingAs($employee)
            ->from(route('companies.lessons.show', [$abate, $link]))
            ->post(route('companies.lessons.certificate.store', [$abate, $link]), [
                'certificate' => UploadedFile::fake()->create('notes.txt', 20, 'text/plain'),
            ])
            ->assertRedirect(route('companies.lessons.show', [$abate, $link]))
            ->assertSessionHasErrors('certificate');

        $this->assertSame(0, Certificate::query()->withoutGlobalScopes()->count());
    }

    public function test_one_company_cannot_see_another_companys_records_or_certificates(): void
    {
        Storage::fake('local');

        [$abate, $harbour, $abateAdmin] = $this->twoCompanies();
        $abateEmployee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        $harbourAdmin = User::query()->where('email', 'harbour-admin@example.com')->firstOrFail();
        $harbourEmployee = User::query()->where('email', 'harbour-employee@example.com')->firstOrFail();
        [, $abateText, $abateVideo, $abateLink] = $this->assignedPath($abate, $abateAdmin, $abateEmployee);

        $this->actingAs($abateEmployee)
            ->post(route('companies.lessons.complete', [$abate, $abateText]))
            ->assertRedirect();
        $this->actingAs($abateEmployee)
            ->post(route('companies.lessons.complete', [$abate, $abateVideo]))
            ->assertRedirect();

        $this->actingAs($abateEmployee)
            ->post(route('companies.lessons.certificate.store', [$abate, $abateLink]), [
                'certificate' => UploadedFile::fake()->create('abate.pdf', 80, 'application/pdf'),
            ])
            ->assertRedirect();

        $certificate = Certificate::query()->withoutGlobalScopes()->firstOrFail();

        $harbourLesson = Lesson::factory()->link()->create([
            'company_id' => $harbour->id,
            'title' => 'Harbour course',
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

        $this->actingAs($harbourAdmin)
            ->get(route('companies.records.index', $abate))
            ->assertNotFound();

        $this->actingAs($harbourAdmin)
            ->get(route('companies.records.export', $abate))
            ->assertNotFound();

        $this->actingAs($harbourAdmin)
            ->get(route('companies.records.certificates', $abate))
            ->assertNotFound();

        $this->actingAs($harbourAdmin)
            ->get(route('companies.records.index', $harbour))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('rows', 1)
                ->where('rows.0.email', 'harbour-employee@example.com')
                ->where('rows.0.path', 'Harbour path'));

        $this->actingAs($harbourAdmin)
            ->get(route('companies.certificates.show', [$abate, $certificate]))
            ->assertNotFound();

        $this->actingAs($harbourAdmin)
            ->get(route('companies.certificates.show', [$harbour, $certificate]))
            ->assertNotFound();

        $this->actingAs($harbourEmployee)
            ->get(route('companies.certificates.show', [$harbour, $certificate]))
            ->assertNotFound();

        $this->actingAs($harbourEmployee)
            ->post(route('companies.lessons.certificate.store', [$abate, $abateLink]), [
                'certificate' => UploadedFile::fake()->create('stolen.pdf', 40, 'application/pdf'),
            ])
            ->assertNotFound();

        $this->actingAs($abateEmployee)
            ->get(route('companies.records.index', $abate))
            ->assertNotFound();

        $export = $this->actingAs($harbourAdmin)
            ->get(route('companies.records.export', $harbour));
        $export->assertOk();
        $this->assertStringNotContainsString('Abate Employee', $export->streamedContent());
        $this->assertStringNotContainsString('abate.pdf', $export->streamedContent());
    }

    public function test_employee_cannot_upload_a_certificate_for_a_text_lesson(): void
    {
        Storage::fake('local');

        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        [, $text] = $this->assignedPath($abate, $abateAdmin, $employee);

        $this->actingAs($employee)
            ->post(route('companies.lessons.certificate.store', [$abate, $text]), [
                'certificate' => UploadedFile::fake()->create('site.pdf', 40, 'application/pdf'),
            ])
            ->assertForbidden();

        $this->assertSame(0, Certificate::query()->withoutGlobalScopes()->count());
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

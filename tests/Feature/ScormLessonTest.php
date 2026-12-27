<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Company;
use App\Models\LearningPath;
use App\Models\LearningPathLesson;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Membership;
use App\Models\ScormSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use ZipArchive;

class ScormLessonTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_upload_a_scorm_12_package(): void
    {
        Storage::fake('local');
        [$abate, , $abateAdmin] = $this->twoCompanies();

        $this->actingAs($abateAdmin)
            ->post(route('companies.lessons.store', $abate), [
                'title' => 'Leadership foundations',
                'type' => Lesson::TYPE_SCORM,
                'package' => $this->scormZip('1.2', 'scormdriver/indexAPI.html'),
            ])
            ->assertRedirect();

        $lesson = Lesson::query()->where('title', 'Leadership foundations')->firstOrFail();

        $this->assertSame(Lesson::TYPE_SCORM, $lesson->type);
        $this->assertSame('1.2', $lesson->scorm_version);
        $this->assertSame('scormdriver/indexAPI.html', $lesson->scorm_launch_path);
        $this->assertTrue(Storage::disk('local')->exists($lesson->scorm_disk_path.'/scormdriver/indexAPI.html'));

        $this->actingAs($abateAdmin)
            ->get(route('companies.lessons.show', [$abate, $lesson]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/lessons/show')
                ->where('lesson.type', Lesson::TYPE_SCORM)
                ->where('scorm.version', '1.2')
                ->where('canComplete', false)
                ->where('scorm.canTrack', false));
    }

    public function test_admin_can_upload_a_scorm_2004_package(): void
    {
        Storage::fake('local');
        [$abate, , $abateAdmin] = $this->twoCompanies();

        $this->actingAs($abateAdmin)
            ->post(route('companies.lessons.store', $abate), [
                'title' => 'WHMIS 2004',
                'type' => Lesson::TYPE_SCORM,
                'package' => $this->scormZip('2004', 'index_lms.html'),
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('lessons', [
            'company_id' => $abate->id,
            'title' => 'WHMIS 2004',
            'type' => Lesson::TYPE_SCORM,
            'scorm_version' => '2004',
            'scorm_launch_path' => 'index_lms.html',
        ]);
    }

    public function test_a_zip_without_a_manifest_is_rejected(): void
    {
        Storage::fake('local');
        [$abate, , $abateAdmin] = $this->twoCompanies();

        $this->actingAs($abateAdmin)
            ->from(route('companies.lessons.index', $abate))
            ->post(route('companies.lessons.store', $abate), [
                'title' => 'Broken package',
                'type' => Lesson::TYPE_SCORM,
                'package' => $this->zipWithFiles([
                    'index.html' => '<html></html>',
                ]),
            ])
            ->assertRedirect(route('companies.lessons.index', $abate))
            ->assertSessionHasErrors('package');

        $this->assertDatabaseMissing('lessons', ['title' => 'Broken package']);
    }

    public function test_a_package_with_an_unsafe_path_is_rejected(): void
    {
        Storage::fake('local');
        [$abate, , $abateAdmin] = $this->twoCompanies();

        $this->actingAs($abateAdmin)
            ->from(route('companies.lessons.index', $abate))
            ->post(route('companies.lessons.store', $abate), [
                'title' => 'Unsafe package',
                'type' => Lesson::TYPE_SCORM,
                'package' => $this->zipWithFiles([
                    'imsmanifest.xml' => $this->manifest('1.2', 'index.html'),
                    'index.html' => '<html></html>',
                    '../escape.txt' => 'nope',
                ]),
            ])
            ->assertRedirect(route('companies.lessons.index', $abate))
            ->assertSessionHasErrors('package');

        $this->assertDatabaseMissing('lessons', ['title' => 'Unsafe package']);
    }

    public function test_assigned_employee_can_open_the_course_and_finish_it_from_scorm(): void
    {
        Storage::fake('local');
        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();

        $this->actingAs($abateAdmin)
            ->post(route('companies.lessons.store', $abate), [
                'title' => 'Site SCORM',
                'type' => Lesson::TYPE_SCORM,
                'package' => $this->scormZip('1.2', 'index.html'),
            ])
            ->assertRedirect();

        $lesson = Lesson::query()->where('title', 'Site SCORM')->firstOrFail();
        $path = LearningPath::factory()->create([
            'company_id' => $abate->id,
            'title' => 'SCORM path',
        ]);
        LearningPathLesson::factory()->create([
            'company_id' => $abate->id,
            'learning_path_id' => $path->id,
            'lesson_id' => $lesson->id,
            'position' => 1,
        ]);
        Assignment::factory()->create([
            'company_id' => $abate->id,
            'learning_path_id' => $path->id,
            'user_id' => $employee->id,
            'assigned_by' => $abateAdmin->id,
        ]);

        $this->actingAs($employee)
            ->get(route('companies.lessons.show', [$abate, $lesson]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('scorm.canTrack', true)
                ->where('completed', false)
                ->where('canComplete', false));

        $course = $this->actingAs($employee)
            ->get('/companies/abate/lessons/'.$lesson->id.'/scorm/index.html');

        $course->assertOk();
        $this->assertStringContainsString(
            'SCORM course',
            (string) $course->streamedContent(),
        );

        $this->actingAs($employee)
            ->post(route('companies.lessons.complete', [$abate, $lesson]))
            ->assertNotFound();

        $this->actingAs($employee)
            ->postJson(route('companies.lessons.scorm.commit', [$abate, $lesson]), [
                'cmi' => [
                    'cmi.core.lesson_status' => 'incomplete',
                    'cmi.suspend_data' => 'page-2',
                ],
                'lesson_status' => 'incomplete',
            ])
            ->assertOk()
            ->assertJson(['saved' => true, 'completed' => false]);

        $this->assertSame(0, LessonProgress::query()->withoutGlobalScopes()->count());
        $this->assertDatabaseHas('scorm_sessions', [
            'lesson_id' => $lesson->id,
            'user_id' => $employee->id,
            'lesson_status' => 'incomplete',
        ]);

        $this->actingAs($employee)
            ->postJson(route('companies.lessons.scorm.commit', [$abate, $lesson]), [
                'cmi' => [
                    'cmi.core.lesson_status' => 'completed',
                    'cmi.core.score.raw' => '90',
                    'cmi.suspend_data' => 'page-2',
                ],
                'lesson_status' => 'completed',
                'score' => 90,
            ])
            ->assertOk()
            ->assertJson(['saved' => true, 'completed' => true]);

        $this->assertDatabaseHas('lesson_progress', [
            'lesson_id' => $lesson->id,
            'user_id' => $employee->id,
            'status' => LessonProgress::STATUS_COMPLETED,
            'recorded_by' => LessonProgress::RECORDED_BY_SCORM,
        ]);

        $this->actingAs($employee)
            ->get(route('companies.lessons.show', [$abate, $lesson, 'path' => $path->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('completed', true)
                ->where('nextLesson', null));

        $this->actingAs($employee)
            ->get(route('companies.paths.show', [$abate, $path]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('progress.status', 'Ready to sign')
                ->where('lessons.0.done', true));
    }

    public function test_a_completed_scorm_lesson_offers_the_next_unfinished_lesson(): void
    {
        Storage::fake('local');
        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();

        $this->actingAs($abateAdmin)
            ->post(route('companies.lessons.store', $abate), [
                'title' => 'Leadership foundations',
                'type' => Lesson::TYPE_SCORM,
                'package' => $this->scormZip('1.2', 'index.html'),
            ])
            ->assertRedirect();
        $this->actingAs($abateAdmin)
            ->post(route('companies.lessons.store', $abate), [
                'title' => 'Inclusive job postings',
                'type' => Lesson::TYPE_SCORM,
                'package' => $this->scormZip('1.2', 'index.html'),
            ])
            ->assertRedirect();

        $first = Lesson::query()->where('title', 'Leadership foundations')->firstOrFail();
        $second = Lesson::query()->where('title', 'Inclusive job postings')->firstOrFail();
        $path = LearningPath::factory()->create([
            'company_id' => $abate->id,
            'title' => 'SCORM check path',
        ]);
        LearningPathLesson::factory()->create([
            'company_id' => $abate->id,
            'learning_path_id' => $path->id,
            'lesson_id' => $first->id,
            'position' => 1,
        ]);
        LearningPathLesson::factory()->create([
            'company_id' => $abate->id,
            'learning_path_id' => $path->id,
            'lesson_id' => $second->id,
            'position' => 2,
        ]);
        Assignment::factory()->create([
            'company_id' => $abate->id,
            'learning_path_id' => $path->id,
            'user_id' => $employee->id,
            'assigned_by' => $abateAdmin->id,
        ]);

        $this->actingAs($employee)
            ->postJson(route('companies.lessons.scorm.commit', [$abate, $first]), [
                'cmi' => ['cmi.core.lesson_status' => 'completed'],
                'lesson_status' => 'completed',
            ])
            ->assertOk()
            ->assertJson(['saved' => true, 'completed' => true]);

        $this->actingAs($employee)
            ->get(route('companies.lessons.show', [$abate, $first, 'path' => $path->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('completed', true)
                ->where('nextLesson.id', $second->id)
                ->where('nextLesson.title', 'Inclusive job postings'));
    }

    public function test_one_company_cannot_open_another_companys_scorm_files(): void
    {
        Storage::fake('local');
        [$abate, $harbour, $abateAdmin] = $this->twoCompanies();
        $harbourAdmin = User::query()->where('email', 'harbour-admin@example.com')->firstOrFail();

        $this->actingAs($harbourAdmin)
            ->post(route('companies.lessons.store', $harbour), [
                'title' => 'Harbour SCORM',
                'type' => Lesson::TYPE_SCORM,
                'package' => $this->scormZip('1.2', 'index.html'),
            ])
            ->assertRedirect();

        $lesson = Lesson::query()->withoutGlobalScopes()->where('title', 'Harbour SCORM')->firstOrFail();

        $this->actingAs($abateAdmin)
            ->get('/companies/harbour/lessons/'.$lesson->id.'/scorm/index.html')
            ->assertNotFound();

        $this->actingAs($abateAdmin)
            ->get('/companies/abate/lessons/'.$lesson->id.'/scorm/index.html')
            ->assertNotFound();

        $this->actingAs($abateAdmin)
            ->postJson(route('companies.lessons.scorm.commit', [$harbour, $lesson]), [
                'cmi' => ['cmi.core.lesson_status' => 'completed'],
                'lesson_status' => 'completed',
            ])
            ->assertNotFound();
    }

    public function test_admin_preview_does_not_record_progress(): void
    {
        Storage::fake('local');
        [$abate, , $abateAdmin] = $this->twoCompanies();

        $this->actingAs($abateAdmin)
            ->post(route('companies.lessons.store', $abate), [
                'title' => 'Preview SCORM',
                'type' => Lesson::TYPE_SCORM,
                'package' => $this->scormZip('1.2', 'index.html'),
            ])
            ->assertRedirect();

        $lesson = Lesson::query()->where('title', 'Preview SCORM')->firstOrFail();

        $this->actingAs($abateAdmin)
            ->get('/companies/abate/lessons/'.$lesson->id.'/scorm/index.html')
            ->assertOk();

        $this->actingAs($abateAdmin)
            ->postJson(route('companies.lessons.scorm.commit', [$abate, $lesson]), [
                'cmi' => ['cmi.core.lesson_status' => 'completed'],
                'lesson_status' => 'completed',
            ])
            ->assertOk()
            ->assertJson(['saved' => false, 'completed' => false]);

        $this->assertSame(0, ScormSession::query()->withoutGlobalScopes()->count());
        $this->assertSame(0, LessonProgress::query()->withoutGlobalScopes()->count());
    }

    private function scormZip(string $version, string $launch): UploadedFile
    {
        return $this->zipWithFiles([
            'imsmanifest.xml' => $this->manifest($version, $launch),
            $launch => '<html><body>SCORM course</body></html>',
        ]);
    }

    /**
     * @param  array<string, string>  $files
     */
    private function zipWithFiles(array $files): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'scorm');
        $this->assertNotFalse($path);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE));

        foreach ($files as $name => $contents) {
            $zip->addFromString($name, $contents);
        }

        $zip->close();

        return new UploadedFile($path, 'course.zip', 'application/zip', null, true);
    }

    private function manifest(string $version, string $launch): string
    {
        $schema = $version === '2004' ? '2004 3rd Edition' : '1.2';
        $adlcp = $version === '2004'
            ? 'http://www.adlnet.org/xsd/adlcp_v1p3'
            : 'http://www.adlnet.org/xsd/adlcp_rootv1p2';

        return <<<XML
<?xml version="1.0"?>
<manifest identifier="course" xmlns="http://www.imsproject.org/xsd/imscp_rootv1p1p2" xmlns:adlcp="{$adlcp}">
  <metadata>
    <schema>ADL SCORM</schema>
    <schemaversion>{$schema}</schemaversion>
  </metadata>
  <organizations default="org">
    <organization identifier="org">
      <title>Course</title>
      <item identifier="item1" identifierref="res1">
        <title>Course</title>
      </item>
    </organization>
  </organizations>
  <resources>
    <resource identifier="res1" type="webcontent" adlcp:scormtype="sco" href="{$launch}">
      <file href="{$launch}" />
    </resource>
  </resources>
</manifest>
XML;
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

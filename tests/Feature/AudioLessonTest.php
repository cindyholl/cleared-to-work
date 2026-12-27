<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\AudioSection;
use App\Models\AudioSectionProgress;
use App\Models\Company;
use App\Models\LearningPath;
use App\Models\LearningPathLesson;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Membership;
use App\Models\User;
use App\Support\Mp3Duration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AudioLessonTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_admin_cannot_add_an_audio_lesson(): void
    {
        [$abate, , $admin] = $this->twoCompanies();

        $this->actingAs($admin)
            ->post(route('companies.lessons.store', $abate), [
                'title' => 'Worker audio',
                'type' => Lesson::TYPE_AUDIO,
            ])
            ->assertSessionHasErrors('type');

        $this->assertDatabaseMissing('lessons', [
            'title' => 'Worker audio',
            'type' => Lesson::TYPE_AUDIO,
        ]);
    }

    public function test_platform_owner_can_add_an_audio_lesson_and_section(): void
    {
        Storage::fake('local');
        [$abate, , , , $owner] = $this->twoCompanies();

        $this->actingAs($owner)
            ->post(route('companies.lessons.store', $abate), [
                'title' => 'Worker audio',
                'type' => Lesson::TYPE_AUDIO,
            ])
            ->assertRedirect();

        $lesson = Lesson::query()->where('title', 'Worker audio')->firstOrFail();
        $section = AudioSection::query()->where('lesson_id', $lesson->id)->firstOrFail();

        $this->assertSame('Worker audio', $section->title);
        $this->assertSame(1, $section->position);

        $this->actingAs($owner)
            ->post(route('companies.lessons.audio.sections.update', [$abate, $lesson, $section]), [
                'title' => 'Worker audio',
                'transcript' => 'Employers and workers share responsibility for a safe workplace.',
                'recap' => 'Know your rights and your duties.',
            ])
            ->assertRedirect();

        $this->actingAs($owner)
            ->post(route('companies.lessons.audio.sections.files', [$abate, $lesson, $section]), [
                'audio' => new UploadedFile(
                    base_path('tests/Fixtures/tone.mp3'),
                    'tone.mp3',
                    'audio/mpeg',
                    null,
                    true,
                ),
            ])
            ->assertRedirect();

        $section->refresh();

        $this->assertNotNull($section->audio_path);
        $this->assertTrue(Storage::disk('local')->exists($section->audio_path));
        $this->assertGreaterThan(1500, $section->duration_ms);
        $this->assertSame(
            Mp3Duration::milliseconds(base_path('tests/Fixtures/tone.mp3')),
            $section->duration_ms,
        );
    }

    public function test_a_replacement_mp3_stays_in_place_after_upload(): void
    {
        Storage::fake('local');
        [$abate, , , , $owner] = $this->twoCompanies();

        $this->actingAs($owner)
            ->post(route('companies.lessons.store', $abate), [
                'title' => 'Worker audio',
                'type' => Lesson::TYPE_AUDIO,
            ])
            ->assertRedirect();

        $lesson = Lesson::query()->where('title', 'Worker audio')->firstOrFail();
        $section = AudioSection::query()->where('lesson_id', $lesson->id)->firstOrFail();

        $this->actingAs($owner)
            ->post(route('companies.lessons.audio.sections.files', [$abate, $lesson, $section]), [
                'audio' => new UploadedFile(
                    base_path('tests/Fixtures/tone.mp3'),
                    'first-take.mp3',
                    'audio/mpeg',
                    null,
                    true,
                ),
            ])
            ->assertRedirect();

        $this->actingAs($owner)
            ->post(route('companies.lessons.audio.sections.files', [$abate, $lesson, $section]), [
                'audio' => new UploadedFile(
                    base_path('tests/Fixtures/tone.mp3'),
                    'second-take.mp3',
                    'audio/mpeg',
                    null,
                    true,
                ),
            ])
            ->assertRedirect();

        $section->refresh();

        $this->assertSame('second-take.mp3', $section->audio_original_name);
        $this->assertNotNull($section->audio_path);
        $this->assertTrue(Storage::disk('local')->exists($section->audio_path));
        $this->assertGreaterThan(0, Storage::disk('local')->size($section->audio_path));

        $this->actingAs($owner)
            ->from(route('companies.lessons.show', [$abate, $lesson]))
            ->post(route('companies.lessons.audio.sections.files', [$abate, $lesson, $section]), [
                'audio' => UploadedFile::fake()->createWithContent('broken.mp3', 'not an mp3'),
            ])
            ->assertRedirect(route('companies.lessons.show', [$abate, $lesson]))
            ->assertSessionHasErrors('audio');

        $section->refresh();

        $this->assertSame('second-take.mp3', $section->audio_original_name);
        $this->assertTrue(Storage::disk('local')->exists((string) $section->audio_path));
    }

    public function test_audio_file_requires_permission_and_supports_byte_ranges(): void
    {
        Storage::fake('local');
        [$abate, $harbour, $admin, $employee, $owner, $harbourEmployee] = $this->twoCompanies();
        [$lesson, $section] = $this->readyLesson($abate, $owner, $employee);

        $url = route('companies.lessons.audio.file', [$abate, $lesson, $section, 'audio']);

        $this->post('/logout');
        $this->get($url)->assertRedirect();

        $this->actingAs($harbourEmployee)
            ->get($url)
            ->assertNotFound();

        $this->actingAs($employee)
            ->get($url)
            ->assertOk()
            ->assertHeader('Content-Type', 'audio/mpeg')
            ->assertHeader('Accept-Ranges', 'bytes')
            ->assertHeader('Cache-Control', 'max-age=0, must-revalidate, private');

        $range = $this->actingAs($employee)
            ->withHeaders(['Range' => 'bytes=0-15'])
            ->get($url);

        $range->assertStatus(206);
        $range->assertHeader('Content-Range');
        $this->assertStringStartsWith('bytes 0-15/', (string) $range->headers->get('Content-Range'));
        $this->assertSame('16', $range->headers->get('Content-Length'));

        $this->actingAs($admin)
            ->get(route('companies.lessons.show', [$abate, $lesson]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/lessons/show')
                ->where('lesson.type', Lesson::TYPE_AUDIO)
                ->where('canComplete', false)
                ->where('canEditAudio', false)
                ->missing('audio.sections.0.questions'));
    }

    public function test_skipping_ahead_does_not_complete_a_section(): void
    {
        Storage::fake('local');
        [$abate, , , $employee, $owner] = $this->twoCompanies();
        [$lesson, $section, $assignment] = $this->readyLesson($abate, $owner, $employee);
        $duration = (int) $section->duration_ms;

        $this->actingAs($employee)
            ->postJson(route('companies.lessons.audio.progress', [$abate, $lesson]), [
                'section_id' => $section->id,
                'path' => $assignment->learning_path_id,
                'position_ms' => $duration,
                'ranges' => [[$duration - 200, $duration]],
            ])
            ->assertOk()
            ->assertJsonPath('section.completed', false)
            ->assertJsonPath('lesson_completed', false);

        $progress = AudioSectionProgress::query()->firstOrFail();
        $this->assertLessThan(500, $progress->furthest_ms);
    }

    public function test_formatted_transcript_keeps_scene_boxes_and_drops_unsafe_markup(): void
    {
        Storage::fake('local');
        [$abate, , , $employee, $owner] = $this->twoCompanies();
        [$lesson, $section, $assignment] = $this->readyLesson($abate, $owner, $employee);

        $this->actingAs($owner)
            ->post(route('companies.lessons.audio.sections.update', [$abate, $lesson, $section]), [
                'title' => 'Worker audio',
                'transcript' => '<h2>Before you start</h2><p class="sound">[Opening chime]</p><div class="scene"><p><strong>Trainer:</strong> Slide two.</p></div><script>alert(1)</script>',
                'recap' => 'Know your rights and your duties.',
            ])
            ->assertRedirect();

        $section->refresh();

        $this->assertStringContainsString('<div class="scene">', (string) $section->transcript);
        $this->assertStringContainsString('<p class="sound">[Opening chime]</p>', (string) $section->transcript);
        $this->assertStringNotContainsString('<script', (string) $section->transcript);

        $this->actingAs($employee)
            ->get(route('companies.lessons.show', [$abate, $lesson, 'path' => $assignment->learning_path_id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('audio.sections.0.transcript_html', $section->transcript));
    }

    public function test_transcript_confirmation_completes_the_audio_lesson_without_a_quiz(): void
    {
        Storage::fake('local');
        [$abate, , , $employee, $owner] = $this->twoCompanies();
        [$lesson, $section, $assignment] = $this->readyLesson($abate, $owner, $employee);
        $duration = (int) $section->duration_ms;

        $this->actingAs($employee)
            ->get(route('companies.lessons.show', [$abate, $lesson, 'path' => $assignment->learning_path_id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('audio.sections.0.transcript', 'Employers and workers share responsibility for a safe workplace.'));

        $this->actingAs($employee)
            ->postJson(route('companies.lessons.audio.transcript', [$abate, $lesson]), [
                'section_id' => $section->id,
                'path' => $assignment->learning_path_id,
            ])
            ->assertOk()
            ->assertJsonPath('section.completed', true)
            ->assertJsonPath('lesson_completed', true);

        $this->assertDatabaseHas('lesson_progress', [
            'assignment_id' => $assignment->id,
            'lesson_id' => $lesson->id,
            'recorded_by' => LessonProgress::RECORDED_BY_AUDIO,
            'content_version' => $lesson->fresh()->content_version,
        ]);

        $this->assertNotNull($duration);
    }

    public function test_a_section_with_no_transcript_cannot_be_confirmed_by_reading(): void
    {
        Storage::fake('local');
        [$abate, , , $employee, $owner] = $this->twoCompanies();
        [$lesson, $section, $assignment] = $this->readyLesson($abate, $owner, $employee);

        $section->forceFill(['transcript' => null])->save();

        $this->actingAs($employee)
            ->postJson(route('companies.lessons.audio.transcript', [$abate, $lesson]), [
                'section_id' => $section->id,
                'path' => $assignment->learning_path_id,
            ])
            ->assertStatus(422);

        $this->assertDatabaseMissing('lesson_progress', [
            'assignment_id' => $assignment->id,
            'lesson_id' => $lesson->id,
        ]);
        $this->assertNull(
            AudioSectionProgress::query()->where('audio_section_id', $section->id)->value('transcript_confirmed_at'),
        );
    }

    /**
     * @return array{0: Lesson, 1: AudioSection, 2: Assignment}
     */
    private function readyLesson(Company $company, User $owner, User $employee): array
    {
        $this->actingAs($owner)
            ->post(route('companies.lessons.store', $company), [
                'title' => 'Worker audio',
                'type' => Lesson::TYPE_AUDIO,
            ]);

        $lesson = Lesson::query()->where('title', 'Worker audio')->firstOrFail();
        $section = AudioSection::query()->where('lesson_id', $lesson->id)->firstOrFail();

        $this->actingAs($owner)
            ->post(route('companies.lessons.audio.sections.update', [$company, $lesson, $section]), [
                'title' => 'Worker audio',
                'transcript' => 'Employers and workers share responsibility for a safe workplace.',
                'recap' => 'Know your rights and your duties.',
            ])
            ->assertRedirect();

        $this->actingAs($owner)
            ->post(route('companies.lessons.audio.sections.files', [$company, $lesson, $section]), [
                'audio' => new UploadedFile(
                    base_path('tests/Fixtures/tone.mp3'),
                    'tone.mp3',
                    'audio/mpeg',
                    null,
                    true,
                ),
            ]);

        $path = LearningPath::factory()->create([
            'company_id' => $company->id,
            'title' => 'New hire',
        ]);

        LearningPathLesson::query()->create([
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'lesson_id' => $lesson->id,
            'position' => 1,
        ]);

        $assignment = Assignment::factory()->create([
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'user_id' => $employee->id,
        ]);

        return [$lesson->fresh(), $section->fresh(), $assignment];
    }

    /**
     * @return array{0: Company, 1: Company, 2: User, 3: User, 4: User, 5: User}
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

        $admin = User::factory()->create();
        $employee = User::factory()->create();
        $owner = User::factory()->create(['is_platform_owner' => true]);
        $harbourEmployee = User::factory()->create();

        Membership::factory()->admin()->create([
            'company_id' => $abate->id,
            'user_id' => $admin->id,
        ]);
        Membership::factory()->create([
            'company_id' => $abate->id,
            'user_id' => $employee->id,
        ]);
        Membership::factory()->create([
            'company_id' => $harbour->id,
            'user_id' => $harbourEmployee->id,
        ]);

        return [$abate, $harbour, $admin, $employee, $owner, $harbourEmployee];
    }
}

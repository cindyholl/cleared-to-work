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
use App\Models\StarterAudioSection;
use App\Models\StarterLesson;
use App\Models\StarterPathItem;
use App\Models\StarterPathModule;
use App\Models\StarterPathPart;
use App\Models\User;
use App\Support\CompanyBilling;
use App\Support\StarterPathSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use ZipArchive;

class StarterPathTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_owner_can_open_the_starter_path_and_company_admin_cannot(): void
    {
        [$company, $admin, $owner] = $this->people();

        $this->actingAs($owner)
            ->get(route('starter-path.show'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('starter-path/show')
                ->where('path.title', 'Ontario Starter Path'));

        $this->actingAs($admin)
            ->get(route('starter-path.show'))
            ->assertNotFound();

        $this->assertDatabaseMissing('learning_paths', [
            'company_id' => $company->id,
            'is_starter' => true,
        ]);
    }

    public function test_creating_an_audio_lesson_opens_the_first_section(): void
    {
        [, , $owner] = $this->people();

        $module = $this->starterModule();

        $this->actingAs($owner)
            ->post(route('starter-path.lessons.store'), [
                'title' => 'Worker audio',
                'type' => Lesson::TYPE_AUDIO,
                'module_id' => $module->id,
            ])
            ->assertRedirect();

        $lesson = StarterLesson::query()->where('title', 'Worker audio')->firstOrFail();

        $this->assertDatabaseHas('starter_audio_sections', [
            'starter_lesson_id' => $lesson->id,
            'title' => 'Worker audio',
            'position' => 1,
        ]);

        $this->actingAs($owner)
            ->get(route('starter-path.lessons.show', $lesson))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('starter-path/lesson')
                ->has('audio.sections', 1)
                ->where('audio.sections.0.title', 'Worker audio'));

        $section = StarterAudioSection::query()->where('starter_lesson_id', $lesson->id)->firstOrFail();

        $this->actingAs($owner)
            ->post(route('starter-path.lessons.audio.sections.update', [$lesson, $section]), [
                'title' => 'Worker audio',
                'transcript' => '<div class="scene"><p class="sound">[Opening chime]</p><p><strong>Narrator:</strong> Welcome.</p></div>',
            ])
            ->assertRedirect();

        $section->refresh();

        $this->assertStringContainsString('<div class="scene">', (string) $section->transcript);

        $this->actingAs($owner)
            ->get(route('starter-path.lessons.show', $lesson))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('audio.sections.0.transcript_html', $section->transcript));
    }

    public function test_adding_a_named_lesson_returns_to_the_outline(): void
    {
        [, , $owner] = $this->people();
        $module = $this->starterModule();

        $videoResponse = $this->actingAs($owner)
            ->from(route('starter-path.show'))
            ->post(route('starter-path.lessons.store'), [
                'title' => 'Hazard symbols',
                'type' => Lesson::TYPE_VIDEO,
                'module_id' => $module->id,
            ]);

        $lesson = StarterLesson::query()->where('title', 'Hazard symbols')->firstOrFail();
        $videoItem = StarterPathItem::query()->where('starter_lesson_id', $lesson->id)->firstOrFail();

        $videoResponse->assertRedirect(route('starter-path.show').'#starter-outline-'.$videoItem->id);
        $this->assertSame(Lesson::TYPE_VIDEO, $lesson->type);
        $this->assertNull($lesson->url);

        $this->actingAs($owner)
            ->get(route('starter-path.lessons.show', $lesson))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('lesson.outline_href', '/starter-path#starter-outline-'.$videoItem->id));

        $scormResponse = $this->actingAs($owner)
            ->from(route('starter-path.show'))
            ->post(route('starter-path.lessons.store'), [
                'title' => 'Supplier labels',
                'type' => Lesson::TYPE_SCORM,
                'module_id' => $module->id,
            ]);

        $scorm = StarterLesson::query()->where('title', 'Supplier labels')->firstOrFail();
        $scormItem = StarterPathItem::query()->where('starter_lesson_id', $scorm->id)->firstOrFail();

        $scormResponse->assertRedirect(route('starter-path.show').'#starter-outline-'.$scormItem->id);
        $this->assertSame(Lesson::TYPE_SCORM, $scorm->type);
        $this->assertNull($scorm->scorm_launch_path);

        $this->actingAs($owner)
            ->get(route('starter-path.show'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('starter-path/show')
                ->where('modules.0.intro.0.title', 'Hazard symbols')
                ->where('modules.0.intro.1.title', 'Supplier labels'));
    }

    public function test_empty_starter_path_cannot_be_sent(): void
    {
        [, , $owner] = $this->people();

        $this->actingAs($owner)
            ->from(route('starter-path.show'))
            ->post(route('starter-path.send'))
            ->assertRedirect(route('starter-path.show'))
            ->assertSessionHasErrors('path');
    }

    public function test_sending_the_starter_path_copies_a_locked_lesson_to_each_company(): void
    {
        [$company, $admin, $owner] = $this->people();
        $this->starterAudioLesson('Worker audio', 180000);

        $this->actingAs($owner)
            ->post(route('starter-path.send'))
            ->assertRedirect();

        $path = LearningPath::query()->where('company_id', $company->id)->where('is_starter', true)->firstOrFail();
        $lesson = Lesson::query()->where('company_id', $company->id)->where('title', 'Worker audio')->firstOrFail();

        $this->assertTrue($lesson->locked);
        $this->assertSame('Ontario Starter Path', $path->title);
        $this->assertDatabaseHas('learning_path_lessons', [
            'learning_path_id' => $path->id,
            'lesson_id' => $lesson->id,
        ]);

        $this->actingAs($admin)
            ->post(route('companies.lessons.audio.sections.store', [$company, $lesson]), [
                'title' => 'Changed section',
            ])
            ->assertNotFound();
    }

    public function test_an_extra_audio_section_can_be_removed_and_the_last_section_stays(): void
    {
        [, , $owner] = $this->people();
        $lesson = $this->starterAudioLesson('Worker audio', 180000);
        $opening = StarterAudioSection::query()->where('starter_lesson_id', $lesson->id)->firstOrFail();

        $this->actingAs($owner)
            ->post(route('starter-path.lessons.audio.sections.store', $lesson), [
                'title' => 'TEST',
            ])
            ->assertRedirect();

        $extra = StarterAudioSection::query()
            ->where('starter_lesson_id', $lesson->id)
            ->where('title', 'TEST')
            ->firstOrFail();

        $this->actingAs($owner)
            ->delete(route('starter-path.lessons.audio.sections.destroy', [$lesson, $extra]))
            ->assertRedirect();

        $this->assertDatabaseMissing('starter_audio_sections', ['id' => $extra->id]);
        $this->assertDatabaseHas('starter_audio_sections', [
            'id' => $opening->id,
            'position' => 1,
        ]);

        $this->actingAs($owner)
            ->from(route('starter-path.lessons.show', $lesson))
            ->delete(route('starter-path.lessons.audio.sections.destroy', [$lesson, $opening]))
            ->assertRedirect(route('starter-path.lessons.show', $lesson))
            ->assertSessionHasErrors('section');

        $this->assertDatabaseHas('starter_audio_sections', ['id' => $opening->id]);
    }

    public function test_a_replacement_starter_mp3_stays_in_place_after_upload(): void
    {
        [, , $owner] = $this->people();
        $lesson = $this->starterAudioLesson('Worker audio', 180000);
        $section = StarterAudioSection::query()->where('starter_lesson_id', $lesson->id)->firstOrFail();

        Storage::fake('local');

        $this->actingAs($owner)
            ->post(route('starter-path.lessons.audio.sections.files', [$lesson, $section]), [
                'audio' => new UploadedFile(
                    base_path('tests/Fixtures/tone.mp3'),
                    'first-take.mp3',
                    'audio/mpeg',
                    null,
                    true,
                ),
                'cover' => UploadedFile::fake()->image('cover.png'),
            ])
            ->assertRedirect();

        $this->actingAs($owner)
            ->post(route('starter-path.lessons.audio.sections.files', [$lesson, $section]), [
                'audio' => new UploadedFile(
                    base_path('tests/Fixtures/tone.mp3'),
                    'second-take.mp3',
                    'audio/mpeg',
                    null,
                    true,
                ),
                'cover' => UploadedFile::fake()->image('cover.png'),
            ])
            ->assertRedirect();

        $section->refresh();

        $this->assertSame('second-take.mp3', $section->audio_original_name);
        $this->assertNotNull($section->audio_path);
        $this->assertTrue(Storage::disk('local')->exists($section->audio_path));
        $this->assertNotNull($section->cover_path);
        $this->assertTrue(Storage::disk('local')->exists($section->cover_path));
    }

    public function test_a_caption_file_can_be_uploaded_to_a_starter_audio_section(): void
    {
        [, , $owner] = $this->people();
        $lesson = $this->starterAudioLesson('Worker audio', 180000);
        $section = StarterAudioSection::query()->where('starter_lesson_id', $lesson->id)->firstOrFail();

        Storage::fake('local');

        $this->actingAs($owner)
            ->post(route('starter-path.lessons.audio.sections.files', [$lesson, $section]), [
                'captions' => UploadedFile::fake()->createWithContent(
                    'welcome-captions.vtt',
                    (string) file_get_contents(base_path('tests/Fixtures/welcome-captions.vtt')),
                ),
            ])
            ->assertRedirect();

        $section->refresh();

        $this->assertSame('welcome-captions.vtt', $section->captions_original_name);
        $this->assertNotNull($section->captions_path);

        $this->actingAs($owner)
            ->get(route('starter-path.lessons.show', $lesson))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('starter-path/lesson')
                ->where('audio.sections.0.captions_name', 'welcome-captions.vtt')
                ->has('audio.sections.0.captions', 2)
                ->where('audio.sections.0.captions.0.speaker', null)
                ->where('audio.sections.0.captions.0.content', '[Opening chime]')
                ->where('audio.sections.0.captions.1.speaker', 'NARRATOR')
                ->where('audio.sections.0.captions.1.content', 'Quick thing first.'));
    }

    public function test_platform_owner_can_rename_a_module(): void
    {
        [, $admin, $owner] = $this->people();
        $module = $this->starterModule('Start here: Welcome');

        $this->actingAs($owner)
            ->post(route('starter-path.modules.update', $module), [
                'title' => 'Welcome',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('starter_path_modules', [
            'id' => $module->id,
            'title' => 'Welcome',
        ]);

        $this->actingAs($admin)
            ->post(route('starter-path.modules.update', $module), [
                'title' => 'Changed by a company',
            ])
            ->assertNotFound();
    }

    public function test_platform_owner_can_add_a_part_under_a_module(): void
    {
        [, , $owner] = $this->people();
        $module = $this->starterModule('Section 1 - Worker health and safety awareness');

        $this->actingAs($owner)
            ->post(route('starter-path.parts.store', $module), [
                'title' => 'Rights and duties',
            ])
            ->assertRedirect();

        $part = StarterPathPart::query()->where('title', 'Rights and duties')->firstOrFail();

        $this->actingAs($owner)
            ->get(route('starter-path.show'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('modules.0.title', 'Section 1 - Worker health and safety awareness')
                ->where('modules.0.parts.0.title', 'Rights and duties'));

        $this->actingAs($owner)
            ->post(route('starter-path.parts.update', $part), [
                'title' => 'Know your rights',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('starter_path_parts', [
            'id' => $part->id,
            'title' => 'Know your rights',
        ]);
    }

    public function test_platform_owner_can_move_a_lesson_up_inside_a_later_part(): void
    {
        [$company, $admin, $owner] = $this->people();
        $module = $this->starterModule('Hazards');
        $path = StarterPathSync::path();

        $intro = $this->starterTextLesson($path->id, $module->id, null, 'Before the part', 1);
        $part = StarterPathPart::query()->create([
            'starter_path_module_id' => $module->id,
            'title' => 'Labels',
            'position' => 1,
        ]);
        $first = $this->starterTextLesson($path->id, $module->id, $part->id, 'The Lid and the Dust', 2);
        $second = $this->starterTextLesson($path->id, $module->id, $part->id, 'Read the Label', 3);

        $this->actingAs($owner)
            ->from(route('starter-path.show'))
            ->post(route('starter-path.items.reorder'), [
                'module_id' => $module->id,
                'part_id' => $part->id,
                'item_ids' => [$second->id, $first->id],
            ])
            ->assertRedirect(route('starter-path.show'));

        $ordered = StarterPathItem::query()
            ->where('starter_path_id', $path->id)
            ->orderBy('position')
            ->pluck('id')
            ->all();

        $this->assertSame([$intro->id, $second->id, $first->id], $ordered);
        $this->assertSame([1, 2, 3], StarterPathItem::query()->where('starter_path_id', $path->id)->orderBy('position')->pluck('position')->all());

        $this->actingAs($owner)->post(route('starter-path.send'))->assertRedirect();

        $companyPath = LearningPath::query()->where('company_id', $company->id)->where('is_starter', true)->firstOrFail();
        $companyModule = $companyPath->modules()->firstOrFail();
        $companyPart = $companyModule->parts()->firstOrFail();
        $companyItems = LearningPathLesson::query()
            ->where('learning_path_id', $companyPath->id)
            ->where('learning_path_part_id', $companyPart->id)
            ->orderBy('position')
            ->get();

        $this->assertSame(
            [
                Lesson::query()->where('company_id', $company->id)->where('starter_lesson_id', $second->starter_lesson_id)->value('id'),
                Lesson::query()->where('company_id', $company->id)->where('starter_lesson_id', $first->starter_lesson_id)->value('id'),
            ],
            $companyItems->pluck('lesson_id')->all(),
        );

        $this->actingAs($admin)
            ->from(route('companies.paths.show', [$company, $companyPath]))
            ->post(route('companies.paths.lessons.reorder', [$company, $companyPath]), [
                'module_id' => $companyModule->id,
                'part_id' => $companyPart->id,
                'item_ids' => [$companyItems[1]->id, $companyItems[0]->id],
            ])
            ->assertRedirect(route('companies.paths.show', [$company, $companyPath]));

        $this->assertSame(
            [$companyItems[1]->lesson_id, $companyItems[0]->lesson_id],
            LearningPathLesson::query()
                ->where('learning_path_id', $companyPath->id)
                ->where('learning_path_part_id', $companyPart->id)
                ->orderBy('position')
                ->pluck('lesson_id')
                ->all(),
        );
    }

    public function test_platform_owner_can_move_a_lesson_into_an_empty_part(): void
    {
        [$company, , $owner] = $this->people();
        $module = $this->starterModule('Start here: Welcome');
        $path = StarterPathSync::path();
        $lesson = $this->starterTextLesson($path->id, $module->id, null, 'The Training You Won\'t Sleep Through', 1);
        $part = StarterPathPart::query()->create([
            'starter_path_module_id' => $module->id,
            'title' => 'Part 1: Intro',
            'position' => 1,
        ]);

        $this->actingAs($owner)
            ->from(route('starter-path.show'))
            ->post(route('starter-path.items.move'), [
                'item_id' => $lesson->id,
                'module_id' => $module->id,
                'part_id' => $part->id,
                'index' => 0,
            ])
            ->assertRedirect(route('starter-path.show'));

        $lesson->refresh();
        $this->assertSame($part->id, $lesson->starter_path_part_id);

        $this->actingAs($owner)
            ->get(route('starter-path.show'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('modules.0.intro', [])
                ->where('modules.0.parts.0.lessons.0.title', 'The Training You Won\'t Sleep Through'));

        $this->actingAs($owner)->post(route('starter-path.send'))->assertRedirect();

        $companyPath = LearningPath::query()->where('company_id', $company->id)->where('is_starter', true)->firstOrFail();
        $companyLesson = Lesson::query()
            ->where('company_id', $company->id)
            ->where('starter_lesson_id', $lesson->starter_lesson_id)
            ->firstOrFail();
        $companyPart = $companyPath->modules()->firstOrFail()->parts()->firstOrFail();

        $this->assertSame(
            $companyPart->id,
            LearningPathLesson::query()
                ->where('learning_path_id', $companyPath->id)
                ->where('lesson_id', $companyLesson->id)
                ->value('learning_path_part_id'),
        );
    }

    public function test_platform_owner_can_add_video_link_quiz_and_scorm_starter_lessons(): void
    {
        [$company, $admin, $owner] = $this->people();
        $module = $this->starterModule();

        $this->actingAs($owner)
            ->post(route('starter-path.lessons.store'), [
                'title' => 'Ladder video',
                'type' => Lesson::TYPE_VIDEO,
                'url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
                'module_id' => $module->id,
            ])
            ->assertRedirect();

        $this->actingAs($owner)
            ->post(route('starter-path.lessons.store'), [
                'title' => 'Outside course',
                'type' => Lesson::TYPE_LINK,
                'url' => 'https://example.com/training',
                'module_id' => $module->id,
            ])
            ->assertRedirect();

        $this->actingAs($owner)
            ->post(route('starter-path.lessons.store'), [
                'title' => 'Starter quiz',
                'type' => Lesson::TYPE_QUIZ,
                'module_id' => $module->id,
            ])
            ->assertRedirect();

        $quiz = StarterLesson::query()->where('title', 'Starter quiz')->firstOrFail();

        $this->actingAs($owner)
            ->post(route('starter-path.lessons.quiz', $quiz), [
                'questions' => [
                    [
                        'kind' => 'choice',
                        'prompt' => 'Who shares responsibility for a safe workplace?',
                        'choices' => ['Employers and workers', 'Only visitors'],
                        'correct_index' => 0,
                    ],
                ],
            ])
            ->assertRedirect();

        $this->actingAs($owner)
            ->post(route('starter-path.lessons.store'), [
                'title' => 'Starter SCORM',
                'type' => Lesson::TYPE_SCORM,
                'package' => $this->scormZip(),
                'module_id' => $module->id,
            ])
            ->assertRedirect();

        $this->actingAs($owner)
            ->post(route('starter-path.lessons.store'), [
                'title' => 'Not a video',
                'type' => Lesson::TYPE_VIDEO,
                'url' => 'https://example.com/not-a-video',
                'module_id' => $module->id,
            ])
            ->assertSessionHasErrors('url');

        $video = StarterLesson::query()->where('title', 'Ladder video')->firstOrFail();
        $this->assertSame('youtube', $video->provider);

        $scorm = StarterLesson::query()->where('title', 'Starter SCORM')->firstOrFail();
        $this->actingAs($owner)
            ->get('/starter-path/lessons/'.$scorm->id.'/scorm/index.html')
            ->assertOk();

        $this->actingAs($owner)
            ->post(route('starter-path.send'))
            ->assertRedirect();

        $companyVideo = Lesson::query()->where('company_id', $company->id)->where('title', 'Ladder video')->firstOrFail();
        $companyQuiz = Lesson::query()->where('company_id', $company->id)->where('title', 'Starter quiz')->firstOrFail();
        $companyScorm = Lesson::query()->where('company_id', $company->id)->where('title', 'Starter SCORM')->firstOrFail();

        $this->assertTrue($companyVideo->locked);
        $this->assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', $companyVideo->url);
        $this->assertDatabaseHas('lesson_quiz_questions', [
            'lesson_id' => $companyQuiz->id,
            'prompt' => 'Who shares responsibility for a safe workplace?',
        ]);
        $this->assertTrue($companyScorm->locked);
        $this->assertNotNull($companyScorm->scorm_disk_path);

        $this->actingAs($admin)
            ->get('/companies/abate/lessons/'.$companyScorm->id.'/scorm/index.html')
            ->assertOk();

        $this->actingAs($admin)
            ->post(route('companies.lessons.quiz.save', [$company, $companyQuiz]), [
                'questions' => [
                    [
                        'kind' => 'true_false',
                        'prompt' => 'Changed',
                        'correct_index' => 0,
                    ],
                ],
            ])
            ->assertNotFound();

        Storage::disk('local')->deleteDirectory('starter-scorm/'.$scorm->id);
        Storage::disk('local')->deleteDirectory('scorm/'.$company->id.'/'.$companyScorm->id);
    }

    public function test_trial_keeps_a_starter_video_lesson_closed(): void
    {
        [$company, $admin, $owner, $employee] = $this->people(trial: true);
        $module = $this->starterModule();

        $this->actingAs($owner)
            ->post(route('starter-path.lessons.store'), [
                'title' => 'Ladder video',
                'type' => Lesson::TYPE_VIDEO,
                'url' => 'https://vimeo.com/123456',
                'module_id' => $module->id,
            ])
            ->assertRedirect();

        $this->actingAs($owner)->post(route('starter-path.send'))->assertRedirect();

        $path = LearningPath::query()->where('company_id', $company->id)->where('is_starter', true)->firstOrFail();
        $lesson = Lesson::query()->where('company_id', $company->id)->where('title', 'Ladder video')->firstOrFail();

        Assignment::query()->create([
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'user_id' => $employee->id,
            'assigned_by' => $admin->id,
            'repeat_number' => 1,
        ]);

        $this->actingAs($employee)
            ->get(route('companies.lessons.show', [$company, $lesson]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('starterBlocked', true)
                ->where('starterAccess', 'preview'));
    }

    public function test_removing_a_starter_lesson_removes_it_from_company_paths(): void
    {
        [$company, $admin, $owner] = $this->people();
        $module = $this->starterModule('Hazards');
        $path = StarterPathSync::path();
        $kept = $this->starterTextLesson($path->id, $module->id, null, 'The Lid and the Dust', 1);
        $removed = $this->starterTextLesson($path->id, $module->id, null, 'Read the Label: The Symbols', 2);

        $this->actingAs($owner)->post(route('starter-path.send'))->assertRedirect();

        $companyPath = LearningPath::query()->where('company_id', $company->id)->where('is_starter', true)->firstOrFail();
        $companyRemoved = Lesson::query()
            ->where('company_id', $company->id)
            ->where('starter_lesson_id', $removed->starter_lesson_id)
            ->firstOrFail();
        $ownLesson = Lesson::factory()->create([
            'company_id' => $company->id,
            'title' => 'Site policy',
            'type' => Lesson::TYPE_TEXT,
        ]);

        $this->actingAs($owner)
            ->delete(route('starter-path.items.destroy', $removed))
            ->assertRedirect();

        $this->assertDatabaseMissing('lessons', [
            'id' => $companyRemoved->id,
        ]);
        $this->assertDatabaseMissing('learning_path_lessons', [
            'learning_path_id' => $companyPath->id,
            'lesson_id' => $companyRemoved->id,
        ]);
        $this->assertDatabaseHas('learning_path_lessons', [
            'learning_path_id' => $companyPath->id,
            'lesson_id' => Lesson::query()->where('company_id', $company->id)->where('starter_lesson_id', $kept->starter_lesson_id)->value('id'),
        ]);

        $this->actingAs($admin)
            ->post(route('companies.paths.lessons.store', [$company, $companyPath]), [
                'lesson_id' => $ownLesson->id,
                'module_id' => $companyPath->modules()->firstOrFail()->id,
            ])
            ->assertRedirect();

        $this->actingAs($owner)->post(route('starter-path.send'))->assertRedirect();

        $this->assertDatabaseHas('learning_path_lessons', [
            'learning_path_id' => $companyPath->id,
            'lesson_id' => $ownLesson->id,
        ]);
        $this->assertDatabaseMissing('learning_path_lessons', [
            'learning_path_id' => $companyPath->id,
            'lesson_id' => $companyRemoved->id,
        ]);
    }

    public function test_company_update_keeps_added_lessons_and_does_not_restore_a_removed_starter_lesson(): void
    {
        [$company, $admin, $owner] = $this->people();
        $starterLesson = $this->starterAudioLesson('Worker audio', 180000);

        $this->actingAs($owner)->post(route('starter-path.send'))->assertRedirect();

        $path = LearningPath::query()->where('company_id', $company->id)->where('is_starter', true)->firstOrFail();
        $companyLesson = Lesson::query()->where('company_id', $company->id)->where('starter_lesson_id', $starterLesson->id)->firstOrFail();
        $pathItem = LearningPathLesson::query()->where('learning_path_id', $path->id)->where('lesson_id', $companyLesson->id)->firstOrFail();

        $ownLesson = Lesson::factory()->create([
            'company_id' => $company->id,
            'title' => 'Site policy',
            'type' => Lesson::TYPE_TEXT,
        ]);

        $companyModule = $path->modules()->firstOrFail();

        $this->actingAs($admin)
            ->post(route('companies.paths.lessons.store', [$company, $path]), [
                'lesson_id' => $ownLesson->id,
                'module_id' => $companyModule->id,
            ])
            ->assertRedirect();

        $this->actingAs($admin)
            ->delete(route('companies.paths.lessons.destroy', [$company, $path, $pathItem]))
            ->assertRedirect();

        $starterLesson->forceFill(['title' => 'Worker audio updated'])->save();
        $starterLesson->bumpContentVersion();
        $this->starterAudioLesson('WHMIS audio', 90000);

        $this->actingAs($owner)->post(route('starter-path.send'))->assertRedirect();

        $this->assertDatabaseHas('lessons', [
            'id' => $companyLesson->id,
            'title' => 'Worker audio updated',
        ]);
        $this->assertDatabaseMissing('learning_path_lessons', [
            'learning_path_id' => $path->id,
            'lesson_id' => $companyLesson->id,
        ]);
        $this->assertDatabaseHas('learning_path_lessons', [
            'learning_path_id' => $path->id,
            'lesson_id' => $ownLesson->id,
        ]);
        $this->assertDatabaseHas('lessons', [
            'company_id' => $company->id,
            'title' => 'WHMIS audio',
            'locked' => true,
        ]);
    }

    public function test_removing_a_starter_module_removes_it_from_company_copies(): void
    {
        [$company, , $owner] = $this->people();
        $this->starterModule('Module 1');
        $module = $this->starterModule('Temporary module');
        $this->starterAudioLesson('Worker audio', 60000);

        $this->actingAs($owner)->post(route('starter-path.send'))->assertRedirect();

        $this->actingAs($owner)
            ->delete(route('starter-path.modules.destroy', $module))
            ->assertRedirect();

        $path = LearningPath::query()->where('company_id', $company->id)->where('is_starter', true)->firstOrFail();

        $this->assertDatabaseMissing('learning_path_modules', [
            'learning_path_id' => $path->id,
            'title' => 'Temporary module',
        ]);
        $this->assertDatabaseHas('learning_path_modules', [
            'learning_path_id' => $path->id,
            'title' => 'Module 1',
        ]);
    }

    public function test_company_admin_can_save_starter_text_and_a_later_update_keeps_it(): void
    {
        [$company, $admin, $owner] = $this->people();
        $module = $this->starterModule('Part group');
        $lesson = StarterLesson::query()->create([
            'title' => 'Who Do You Call? Numbers to Save',
            'type' => Lesson::TYPE_TEXT,
            'body' => null,
            'content_version' => 1,
        ]);
        StarterPathItem::query()->create([
            'starter_path_id' => StarterPathSync::path()->id,
            'starter_path_module_id' => $module->id,
            'starter_lesson_id' => $lesson->id,
            'kind' => StarterPathItem::KIND_LESSON,
            'position' => 1,
        ]);

        $this->actingAs($owner)->post(route('starter-path.send'))->assertRedirect();

        $companyLesson = Lesson::query()
            ->where('company_id', $company->id)
            ->where('starter_lesson_id', $lesson->id)
            ->firstOrFail();

        $this->assertNull($companyLesson->body);

        $this->actingAs($admin)
            ->post(route('companies.lessons.body.update', [$company, $companyLesson]), [
                'body' => 'Call the supervisor on 555-0100.',
            ])
            ->assertRedirect();

        $lesson->forceFill(['title' => 'Who Do You Call? Numbers to Save'])->save();
        $lesson->bumpContentVersion();
        $this->actingAs($owner)->post(route('starter-path.send'))->assertRedirect();

        $companyLesson->refresh();

        $this->assertSame('Call the supervisor on 555-0100.', $companyLesson->body);
        $this->assertTrue($companyLesson->starter_text_saved);
        $this->assertTrue($companyLesson->locked);
    }

    public function test_new_company_receives_the_published_starter_path(): void
    {
        [, , $owner] = $this->people();
        $this->starterAudioLesson('Worker audio', 60000);

        $this->actingAs($owner)->post(route('starter-path.send'))->assertRedirect();

        Mail::fake();
        $this->post(route('logout'));

        $this->post(route('signup.store'), [
            'name' => 'Pat Lee',
            'email' => 'pat@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'company' => 'Lee Safety',
            'subdomain' => 'lee-safety',
        ])->assertRedirect();

        $company = Company::query()->where('subdomain', 'lee-safety')->firstOrFail();

        $this->assertDatabaseHas('learning_paths', [
            'company_id' => $company->id,
            'title' => 'Ontario Starter Path',
            'is_starter' => true,
        ]);
    }

    public function test_trial_preview_does_not_complete_a_starter_audio_lesson(): void
    {
        [$company, $admin, $owner, $employee] = $this->people(trial: true);
        $this->starterAudioLesson('Worker audio', 180000);
        $this->actingAs($owner)->post(route('starter-path.send'))->assertRedirect();

        $path = LearningPath::query()->where('company_id', $company->id)->where('is_starter', true)->firstOrFail();
        $lesson = Lesson::query()->where('company_id', $company->id)->where('locked', true)->firstOrFail();
        $section = AudioSection::query()->where('lesson_id', $lesson->id)->firstOrFail();

        $assignment = Assignment::query()->create([
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'user_id' => $employee->id,
            'assigned_by' => $admin->id,
            'repeat_number' => 1,
        ]);

        $this->actingAs($employee)
            ->get(route('companies.lessons.show', [$company, $lesson, 'path' => $path->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('audio.trial_preview.limit_ms', 120000)
                ->where('starterBlocked', false));

        for ($start = 0; $start < 180000; $start += 15000) {
            $this->actingAs($employee)
                ->postJson(route('companies.lessons.audio.progress', [$company, $lesson]), [
                    'section_id' => $section->id,
                    'path' => $path->id,
                    'position_ms' => $start + 15000,
                    'ranges' => [[$start, $start + 15000]],
                ])
                ->assertOk()
                ->assertJsonPath('lesson_completed', false);
        }

        $this->assertSame(120000, (int) AudioSectionProgress::query()->where('audio_section_id', $section->id)->value('furthest_ms'));

        $this->assertDatabaseMissing('lesson_progress', [
            'assignment_id' => $assignment->id,
            'lesson_id' => $lesson->id,
            'status' => LessonProgress::STATUS_COMPLETED,
        ]);

        $this->actingAs($employee)
            ->postJson(route('companies.lessons.audio.transcript', [$company, $lesson]), [
                'section_id' => $section->id,
                'path' => $path->id,
            ])
            ->assertNotFound();
    }

    public function test_ended_trial_locks_the_starter_lesson_and_keeps_company_lessons_open(): void
    {
        [$company, $admin, $owner, $employee] = $this->people(trial: true);
        $this->starterAudioLesson('Worker audio', 180000);
        $this->actingAs($owner)->post(route('starter-path.send'))->assertRedirect();

        $path = LearningPath::query()->where('company_id', $company->id)->where('is_starter', true)->firstOrFail();
        $starterLesson = Lesson::query()->where('company_id', $company->id)->where('locked', true)->firstOrFail();
        $ownLesson = Lesson::factory()->create([
            'company_id' => $company->id,
            'title' => 'Site policy',
            'type' => Lesson::TYPE_TEXT,
            'body' => 'Wear the required safety gear.',
        ]);

        LearningPathLesson::query()->create([
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'lesson_id' => $ownLesson->id,
            'kind' => LearningPathLesson::KIND_LESSON,
            'position' => 2,
        ]);

        Assignment::query()->create([
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'user_id' => $employee->id,
            'assigned_by' => $admin->id,
            'repeat_number' => 1,
        ]);

        $company->forceFill([
            'billing_status' => Company::BILLING_TRIAL,
            'trial_ends_at' => now()->subMinute(),
        ])->save();

        $this->assertSame('locked', CompanyBilling::starterAccess($company->fresh()));

        $this->actingAs($employee)
            ->get(route('companies.lessons.show', [$company, $starterLesson]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('starterBlocked', true)
                ->where('audio', null));

        $this->actingAs($employee)
            ->get(route('companies.lessons.show', [$company, $ownLesson]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('starterBlocked', false)
                ->where('canComplete', true));

        $this->actingAs($admin)
            ->get(route('companies.records.index', $company))
            ->assertOk();
    }

    public function test_paid_company_gets_the_full_starter_lesson(): void
    {
        [$company, $admin, $owner, $employee] = $this->people();
        $this->starterAudioLesson('Worker audio', 180000);
        $this->actingAs($owner)->post(route('starter-path.send'))->assertRedirect();

        $lesson = Lesson::query()->where('company_id', $company->id)->where('locked', true)->firstOrFail();
        $path = LearningPath::query()->where('company_id', $company->id)->where('is_starter', true)->firstOrFail();

        Assignment::query()->create([
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'user_id' => $employee->id,
            'assigned_by' => $admin->id,
            'repeat_number' => 1,
        ]);

        $this->actingAs($employee)
            ->get(route('companies.lessons.show', [$company, $lesson]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('audio.trial_preview', null)
                ->where('starterAccess', 'full'));
    }

    public function test_a_reference_page_stays_at_the_end_of_its_module_and_does_not_block_completion(): void
    {
        [$company, $admin, $owner, $employee] = $this->people();
        $module = $this->starterModule('Welcome');

        $this->actingAs($owner)
            ->post(route('starter-path.lessons.store'), [
                'title' => 'Welcome lesson',
                'type' => Lesson::TYPE_TEXT,
                'module_id' => $module->id,
                'body' => 'Read this welcome.',
            ])
            ->assertRedirect();

        $this->actingAs($owner)
            ->post(route('starter-path.modules.reference', $module), [
                'title' => 'Welcome references',
            ])
            ->assertRedirect();

        $reference = StarterLesson::query()->where('type', Lesson::TYPE_REFERENCE)->firstOrFail();

        $this->actingAs($owner)
            ->post(route('starter-path.modules.reference', $module), [
                'title' => 'Second reference',
            ])
            ->assertRedirect(route('starter-path.lessons.show', $reference));

        $this->actingAs($owner)
            ->post(route('starter-path.lessons.body', $reference), [
                'title' => 'Welcome references',
                'body' => '<style>.card{color:#123456}</style><div class="card"><a href="tel:5550100">555-0100</a><script>alert(1)</script></div>',
            ])
            ->assertRedirect();

        $reference->refresh();
        $this->assertStringContainsString('tel:5550100', (string) $reference->body);
        $this->assertStringContainsString('.card{color:#123456}', (string) $reference->body);
        $this->assertStringNotContainsString('<script>', (string) $reference->body);

        $this->actingAs($owner)
            ->post(route('starter-path.lessons.store'), [
                'title' => 'After the page',
                'type' => Lesson::TYPE_TEXT,
                'module_id' => $module->id,
                'body' => 'One more lesson.',
            ])
            ->assertRedirect();

        $ordered = StarterPathItem::query()->orderBy('position')->with('lesson')->get();
        $this->assertSame('After the page', $ordered->get(1)?->lesson?->title);
        $this->assertSame(Lesson::TYPE_REFERENCE, $ordered->last()?->lesson?->type);

        $this->actingAs($owner)->post(route('starter-path.send'))->assertRedirect();

        $path = LearningPath::query()->where('company_id', $company->id)->where('is_starter', true)->firstOrFail();
        $companyReference = Lesson::query()
            ->where('company_id', $company->id)
            ->where('starter_lesson_id', $reference->id)
            ->firstOrFail();
        $welcome = Lesson::query()->where('company_id', $company->id)->where('title', 'Welcome lesson')->firstOrFail();
        $after = Lesson::query()->where('company_id', $company->id)->where('title', 'After the page')->firstOrFail();

        $this->assertTrue($companyReference->locked);
        $this->assertSame(
            $companyReference->id,
            LearningPathLesson::query()->where('learning_path_id', $path->id)->orderByDesc('position')->value('lesson_id'),
        );

        $this->actingAs($admin)
            ->post(route('companies.lessons.body.update', [$company, $companyReference]), [
                'body' => 'Company wording',
            ])
            ->assertNotFound();

        $referenceItem = LearningPathLesson::query()
            ->where('learning_path_id', $path->id)
            ->where('lesson_id', $companyReference->id)
            ->firstOrFail();

        $this->actingAs($admin)
            ->delete(route('companies.paths.lessons.destroy', [$company, $path, $referenceItem]))
            ->assertNotFound();

        $assignment = Assignment::query()->create([
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'user_id' => $employee->id,
            'assigned_by' => $admin->id,
            'repeat_number' => 1,
        ]);

        $this->actingAs($employee)
            ->get(route('companies.lessons.show', [$company, $companyReference, 'path' => $path->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canComplete', false)
                ->where('lesson.type', Lesson::TYPE_REFERENCE)
                ->where('lessonPlace', null));

        $this->actingAs($employee)
            ->post(route('companies.lessons.complete', [$company, $companyReference]), [
                'path' => $path->id,
            ])
            ->assertNotFound();

        foreach ([$welcome, $after] as $lesson) {
            $this->actingAs($employee)
                ->post(route('companies.lessons.complete', [$company, $lesson]), [
                    'path' => $path->id,
                ])
                ->assertRedirect();
        }

        $this->actingAs($employee)
            ->get(route('companies.paths.show', [$company, $path]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('progress.total', 2)
                ->where('progress.done', 2)
                ->where('progress.lessons_complete', true)
                ->where('modules.0.complete', true)
                ->where('modules.0.reference.title', 'Welcome references')
                ->where('modules.0.intro.0.lesson_number', 1)
                ->where('modules.0.intro.1.lesson_number', 2));

        $this->assertDatabaseMissing('lesson_progress', [
            'assignment_id' => $assignment->id,
            'lesson_id' => $companyReference->id,
        ]);

        $this->actingAs($owner)
            ->post(route('starter-path.lessons.body', $reference), [
                'title' => 'Welcome references',
                'body' => '<p><a href="http://example.com">Old link</a> <a href="https://example.com">Sources</a></p>',
            ])
            ->assertRedirect();

        $reference->refresh();
        $this->assertStringNotContainsString('http://example.com', (string) $reference->body);
        $this->assertStringContainsString('https://example.com', (string) $reference->body);

        $this->actingAs($owner)
            ->post(route('starter-path.lessons.body', $reference), [
                'title' => 'Welcome references',
                'body' => '<p><a href="https://example.com">Sources</a></p>',
                'hide_title' => '1',
            ])
            ->assertRedirect();

        $reference->refresh();
        $companyReference->refresh();
        $this->assertTrue($reference->hide_title);
        $this->assertTrue($companyReference->hide_title);

        $this->actingAs($employee)
            ->get(route('companies.lessons.show', [$company, $companyReference, 'path' => $path->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('lesson.hide_title', true)
                ->where('lesson.type', Lesson::TYPE_REFERENCE));

        $item = StarterPathItem::query()->where('starter_lesson_id', $reference->id)->firstOrFail();

        $this->actingAs($owner)
            ->delete(route('starter-path.items.destroy', $item))
            ->assertRedirect();

        $this->assertDatabaseMissing('starter_lessons', ['id' => $reference->id]);
        $this->assertDatabaseMissing('lessons', ['id' => $companyReference->id]);
        $this->assertDatabaseMissing('learning_path_lessons', ['lesson_id' => $companyReference->id]);
    }

    public function test_a_trial_company_cannot_open_a_starter_reference_page(): void
    {
        [$company, $admin, $owner, $employee] = $this->people(trial: true);
        $module = $this->starterModule();
        $this->starterAudioLesson('Worker audio', 60000);

        $this->actingAs($owner)
            ->post(route('starter-path.modules.reference', $module), [
                'title' => 'Module references',
                'body' => '<p>Call the supervisor.</p>',
            ])
            ->assertRedirect();

        $this->actingAs($owner)->post(route('starter-path.send'))->assertRedirect();

        $path = LearningPath::query()->where('company_id', $company->id)->where('is_starter', true)->firstOrFail();
        $reference = Lesson::query()->where('company_id', $company->id)->where('type', Lesson::TYPE_REFERENCE)->firstOrFail();

        Assignment::query()->create([
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'user_id' => $employee->id,
            'assigned_by' => $admin->id,
            'repeat_number' => 1,
        ]);

        $this->actingAs($employee)
            ->get(route('companies.lessons.show', [$company, $reference, 'path' => $path->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('starterBlocked', true));
    }

    public function test_a_module_is_completed_on_tracking_when_the_policy_is_signed(): void
    {
        [$company, $admin, $owner, $employee] = $this->people();
        $module = $this->starterModule('Worker Health And Safety Awareness');

        $this->actingAs($owner)
            ->post(route('starter-path.lessons.store'), [
                'title' => 'Closing note',
                'type' => Lesson::TYPE_TEXT,
                'module_id' => $module->id,
                'body' => 'You finished the lessons.',
            ])
            ->assertRedirect();

        $this->actingAs($owner)
            ->post(route('starter-path.lessons.store'), [
                'title' => 'Our Policies & Procedures',
                'type' => Lesson::TYPE_POLICY,
                'module_id' => $module->id,
                'body' => '<p>Read this policy.</p>',
            ])
            ->assertRedirect();

        $this->actingAs($owner)->post(route('starter-path.send'))->assertRedirect();

        $path = LearningPath::query()->where('company_id', $company->id)->where('is_starter', true)->firstOrFail();
        $note = Lesson::query()->where('company_id', $company->id)->where('title', 'Closing note')->firstOrFail();
        $policy = Lesson::query()->where('company_id', $company->id)->where('title', 'Our Policies & Procedures')->firstOrFail();
        $assignment = Assignment::query()->create([
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'user_id' => $employee->id,
            'assigned_by' => $admin->id,
            'repeat_number' => 1,
        ]);

        $this->actingAs($employee)
            ->post(route('companies.lessons.complete', [$company, $note]), [
                'path' => $path->id,
            ])
            ->assertRedirect();

        $this->actingAs($admin)
            ->get(route('companies.records.index', $company))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('rows.0.modules.0.title', 'Worker Health And Safety Awareness')
                ->where('rows.0.modules.0.complete', false));

        $this->actingAs($employee)
            ->post(route('companies.lessons.policy.read', [$company, $policy, 'path' => $path->id]))
            ->assertRedirect();

        $image = imagecreatetruecolor(240, 80);
        $white = imagecolorallocate($image, 255, 255, 255);
        $ink = imagecolorallocate($image, 17, 24, 39);
        imagefilledrectangle($image, 0, 0, 239, 79, $white);
        imageline($image, 20, 50, 200, 30, $ink);
        ob_start();
        imagepng($image);
        $signature = 'data:image/png;base64,'.base64_encode((string) ob_get_clean());

        $this->actingAs($employee)
            ->post(route('companies.lessons.policy.sign', [$company, $policy, 'path' => $path->id]), [
                'signature' => $signature,
            ])
            ->assertRedirect();

        $this->actingAs($admin)
            ->get(route('companies.records.index', $company))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('rows.0.modules.0.complete', true));

        $this->actingAs($employee)
            ->get(route('companies.paths.show', [$company, $path]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('modules.0.complete', true));

        $this->assertNotNull($assignment->id);
    }

    /**
     * @return array{0: Company, 1: User, 2: User, 3: User}
     */
    private function people(bool $trial = false): array
    {
        $company = Company::factory()->create([
            'name' => 'Abate',
            'subdomain' => 'abate',
            'billing_status' => $trial ? Company::BILLING_TRIAL : Company::BILLING_CURRENT,
            'trial_ends_at' => $trial ? now()->addDays(Company::TRIAL_DAYS) : null,
            'paid_seats' => $trial ? 0 : 5,
        ]);
        $admin = User::factory()->create();
        $owner = User::factory()->create(['is_platform_owner' => true]);
        $employee = User::factory()->create();

        Membership::factory()->admin()->create([
            'company_id' => $company->id,
            'user_id' => $admin->id,
        ]);
        Membership::factory()->create([
            'company_id' => $company->id,
            'user_id' => $employee->id,
        ]);

        return [$company, $admin, $owner, $employee];
    }

    private function starterAudioLesson(string $title, int $durationMs): StarterLesson
    {
        $path = StarterPathSync::path();
        $lesson = StarterLesson::query()->create([
            'title' => $title,
            'type' => Lesson::TYPE_AUDIO,
            'content_version' => 1,
        ]);

        StarterAudioSection::query()->create([
            'starter_lesson_id' => $lesson->id,
            'position' => 1,
            'title' => 'Opening',
            'duration_ms' => $durationMs,
            'transcript' => 'Employers and workers share responsibility for a safe workplace.',
            'phone_needed' => false,
        ]);

        $module = StarterPathModule::query()->where('starter_path_id', $path->id)->orderBy('position')->first()
            ?? $this->starterModule();
        $position = (int) StarterPathItem::query()->where('starter_path_id', $path->id)->max('position') + 1;

        StarterPathItem::query()->create([
            'starter_path_id' => $path->id,
            'starter_path_module_id' => $module->id,
            'starter_lesson_id' => $lesson->id,
            'kind' => StarterPathItem::KIND_LESSON,
            'position' => $position,
        ]);

        return $lesson;
    }

    private function starterTextLesson(int $pathId, int $moduleId, ?int $partId, string $title, int $position): StarterPathItem
    {
        $lesson = StarterLesson::query()->create([
            'title' => $title,
            'type' => Lesson::TYPE_TEXT,
            'body' => '<p>'.$title.'</p>',
            'content_version' => 1,
        ]);

        return StarterPathItem::query()->create([
            'starter_path_id' => $pathId,
            'starter_path_module_id' => $moduleId,
            'starter_path_part_id' => $partId,
            'starter_lesson_id' => $lesson->id,
            'kind' => StarterPathItem::KIND_LESSON,
            'position' => $position,
        ]);
    }

    private function starterModule(string $title = 'Module 1'): StarterPathModule
    {
        $path = StarterPathSync::path();

        return StarterPathModule::query()->create([
            'starter_path_id' => $path->id,
            'title' => $title,
            'position' => (int) StarterPathModule::query()->where('starter_path_id', $path->id)->max('position') + 1,
        ]);
    }

    private function scormZip(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'scorm');
        $this->assertNotFalse($path);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        $zip->addFromString('imsmanifest.xml', <<<'XML'
<?xml version="1.0"?>
<manifest identifier="course" xmlns="http://www.imsproject.org/xsd/imscp_rootv1p1p2" xmlns:adlcp="http://www.adlnet.org/xsd/adlcp_rootv1p2">
  <metadata>
    <schema>ADL SCORM</schema>
    <schemaversion>1.2</schemaversion>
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
    <resource identifier="res1" type="webcontent" adlcp:scormtype="sco" href="index.html">
      <file href="index.html" />
    </resource>
  </resources>
</manifest>
XML);
        $zip->addFromString('index.html', '<html><body>SCORM course</body></html>');
        $zip->close();

        return new UploadedFile($path, 'course.zip', 'application/zip', null, true);
    }
}

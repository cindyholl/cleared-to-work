<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Company;
use App\Models\LearningPath;
use App\Models\LearningPathLesson;
use App\Models\Lesson;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LearningPathTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_admin_can_add_text_video_and_link_lessons(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();

        $this->actingAs($abateAdmin)
            ->post(route('companies.lessons.store', $abate), [
                'title' => 'Site rules',
                'type' => Lesson::TYPE_TEXT,
                'body' => 'Wear the required safety gear.',
            ])
            ->assertRedirect();

        $this->actingAs($abateAdmin)
            ->post(route('companies.lessons.store', $abate), [
                'title' => 'Ladder video',
                'type' => Lesson::TYPE_VIDEO,
                'url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            ])
            ->assertRedirect();

        $this->actingAs($abateAdmin)
            ->post(route('companies.lessons.store', $abate), [
                'title' => 'WHMIS course',
                'type' => Lesson::TYPE_LINK,
                'url' => 'https://example.com/whmis',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('lessons', [
            'company_id' => $abate->id,
            'title' => 'Site rules',
            'type' => Lesson::TYPE_TEXT,
        ]);
        $this->assertDatabaseHas('lessons', [
            'company_id' => $abate->id,
            'title' => 'Ladder video',
            'type' => Lesson::TYPE_VIDEO,
            'provider' => 'youtube',
        ]);
        $this->assertDatabaseHas('lessons', [
            'company_id' => $abate->id,
            'title' => 'WHMIS course',
            'type' => Lesson::TYPE_LINK,
            'url' => 'https://example.com/whmis',
        ]);

        $this->actingAs($abateAdmin)
            ->get(route('companies.lessons.index', $abate))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/lessons/index')
                ->has('lessons', 3)
                ->where('company.subdomain', 'abate'));
    }

    public function test_video_lessons_must_use_youtube_or_vimeo(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();

        $this->actingAs($abateAdmin)
            ->from(route('companies.lessons.index', $abate))
            ->post(route('companies.lessons.store', $abate), [
                'title' => 'Other video',
                'type' => Lesson::TYPE_VIDEO,
                'url' => 'https://example.com/video',
            ])
            ->assertRedirect(route('companies.lessons.index', $abate))
            ->assertSessionHasErrors('url');

        $this->assertDatabaseMissing('lessons', ['title' => 'Other video']);

        $this->actingAs($abateAdmin)
            ->post(route('companies.lessons.store', $abate), [
                'title' => 'Vimeo clip',
                'type' => Lesson::TYPE_VIDEO,
                'url' => 'https://vimeo.com/123456789',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('lessons', [
            'title' => 'Vimeo clip',
            'provider' => 'vimeo',
        ]);
    }

    public function test_admin_can_put_lessons_in_a_path_and_assign_it(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();

        $text = Lesson::factory()->create([
            'company_id' => $abate->id,
            'title' => 'Site rules',
        ]);
        $video = Lesson::factory()->video()->create([
            'company_id' => $abate->id,
            'title' => 'Ladder video',
        ]);

        $this->actingAs($abateAdmin)
            ->post(route('companies.paths.store', $abate), [
                'title' => 'New worker path',
                'deadline_days' => 14,
            ])
            ->assertRedirect();

        $path = LearningPath::query()->where('title', 'New worker path')->firstOrFail();

        $this->actingAs($abateAdmin)
            ->from(route('companies.paths.show', [$abate, $path]))
            ->post(route('companies.paths.lessons.store', [$abate, $path]), [
                'lesson_id' => $text->id,
            ])
            ->assertRedirect(route('companies.lessons.show', [
                'company' => $abate,
                'lesson' => $text->id,
                'path' => $path->id,
            ]));

        $this->actingAs($abateAdmin)
            ->post(route('companies.paths.lessons.store', [$abate, $path]), [
                'lesson_id' => $video->id,
            ])
            ->assertRedirect();

        $this->actingAs($abateAdmin)
            ->post(route('companies.paths.assignments.store', [$abate, $path]), [
                'user_id' => $employee->id,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('learning_path_lessons', [
            'learning_path_id' => $path->id,
            'lesson_id' => $text->id,
            'position' => 1,
        ]);
        $this->assertDatabaseHas('learning_path_lessons', [
            'learning_path_id' => $path->id,
            'lesson_id' => $video->id,
            'position' => 2,
        ]);
        $assignment = Assignment::query()
            ->where('learning_path_id', $path->id)
            ->where('user_id', $employee->id)
            ->firstOrFail();

        $this->assertSame($abate->id, $assignment->company_id);
        $this->assertSame($abateAdmin->id, $assignment->assigned_by);
        $this->assertSame(1, $assignment->repeat_number);
        $this->assertSame(now()->addDays(14)->toDateString(), $assignment->due_date?->toDateString());

        $this->actingAs($abateAdmin)
            ->get(route('companies.paths.show', [$abate, $path]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/paths/show')
                ->has('lessons', 2)
                ->where('lessons.0.title', 'Site rules')
                ->where('lessons.1.title', 'Ladder video')
                ->has('assignments', 1)
                ->where('assignments.0.email', 'abate-employee@example.com'));
    }

    public function test_one_company_cannot_see_another_companys_lessons_or_assignments(): void
    {
        [$abate, $harbour, $abateAdmin] = $this->twoCompanies();
        $harbourAdmin = User::query()->where('email', 'harbour-admin@example.com')->firstOrFail();
        $harbourEmployee = User::query()->where('email', 'harbour-employee@example.com')->firstOrFail();

        $abateLesson = Lesson::factory()->create([
            'company_id' => $abate->id,
            'title' => 'Abate only lesson',
        ]);
        $harbourLesson = Lesson::factory()->create([
            'company_id' => $harbour->id,
            'title' => 'Harbour only lesson',
        ]);
        $abatePath = LearningPath::factory()->create([
            'company_id' => $abate->id,
            'title' => 'Abate path',
        ]);
        $harbourPath = LearningPath::factory()->create([
            'company_id' => $harbour->id,
            'title' => 'Harbour path',
        ]);
        LearningPathLesson::factory()->create([
            'company_id' => $abate->id,
            'learning_path_id' => $abatePath->id,
            'lesson_id' => $abateLesson->id,
            'position' => 1,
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

        $this->actingAs($abateAdmin)
            ->get(route('companies.lessons.index', $abate))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('lessons', 1)
                ->where('lessons.0.title', 'Abate only lesson')
                ->where('lessons.0.paths', ['Abate path']));

        $this->actingAs($abateAdmin)
            ->get(route('companies.lessons.show', [$harbour, $harbourLesson]))
            ->assertNotFound();

        $this->actingAs($abateAdmin)
            ->get(route('companies.lessons.show', [$abate, $harbourLesson]))
            ->assertNotFound();

        $this->actingAs($abateAdmin)
            ->get(route('companies.paths.show', [$harbour, $harbourPath]))
            ->assertNotFound();

        $this->actingAs($abateAdmin)
            ->get(route('companies.paths.show', [$abate, $harbourPath]))
            ->assertNotFound();

        $this->actingAs($abateAdmin)
            ->post(route('companies.paths.lessons.store', [$abate, $abatePath]), [
                'lesson_id' => $harbourLesson->id,
            ])
            ->assertSessionHasErrors('lesson_id');

        $this->actingAs($abateAdmin)
            ->post(route('companies.paths.assignments.store', [$abate, $abatePath]), [
                'user_id' => $harbourEmployee->id,
            ])
            ->assertSessionHasErrors('user_id');

        $this->assertDatabaseMissing('learning_path_lessons', [
            'learning_path_id' => $abatePath->id,
            'lesson_id' => $harbourLesson->id,
        ]);
        $this->assertDatabaseMissing('assignments', [
            'learning_path_id' => $abatePath->id,
            'user_id' => $harbourEmployee->id,
        ]);
    }

    public function test_employee_cannot_manage_training_but_can_open_an_assigned_path(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        $lesson = Lesson::factory()->create([
            'company_id' => $abate->id,
            'title' => 'Site rules',
            'body' => 'Wear the required safety gear.',
        ]);
        $hidden = Lesson::factory()->create([
            'company_id' => $abate->id,
            'title' => 'Not assigned yet',
        ]);
        $path = LearningPath::factory()->create([
            'company_id' => $abate->id,
            'title' => 'New worker path',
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
            ->post(route('companies.lessons.store', $abate), [
                'title' => 'Employee lesson',
                'type' => Lesson::TYPE_TEXT,
                'body' => 'Should not save.',
            ])
            ->assertForbidden();

        $this->actingAs($employee)
            ->get(route('companies.lessons.index', $abate))
            ->assertNotFound();

        $this->actingAs($employee)
            ->get(route('companies.paths.show', [$abate, $path]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/paths/show')
                ->where('canManage', false)
                ->where('path.title', 'New worker path')
                ->has('lessons', 1)
                ->has('assignments', 0));

        $this->actingAs($employee)
            ->get(route('companies.lessons.show', [$abate, $lesson]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/lessons/show')
                ->where('lesson.title', 'Site rules')
                ->where('canManage', false)
                ->where('returnPath.id', $path->id)
                ->where('returnPath.title', 'New worker path'));

        $this->actingAs($employee)
            ->get(route('companies.lessons.show', [$abate, $hidden]))
            ->assertNotFound();

        $this->actingAs($abateAdmin)
            ->get(route('companies.paths.index', $abate))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/paths/index')
                ->where('canManage', true)
                ->has('paths', 1)
                ->where('paths.0.title', 'New worker path'));

        $this->actingAs($employee)
            ->get(route('companies.paths.index', $abate))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/paths/index')
                ->where('canManage', false)
                ->has('paths', 1)
                ->where('paths.0.title', 'New worker path'));
    }

    public function test_platform_owner_can_add_a_lesson_for_a_company(): void
    {
        [$abate] = $this->twoCompanies();
        $owner = User::factory()->platformOwner()->create();

        $this->actingAs($owner)
            ->post(route('companies.lessons.store', $abate), [
                'title' => 'Owner lesson',
                'type' => Lesson::TYPE_TEXT,
                'body' => 'Added by the platform owner.',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('lessons', [
            'company_id' => $abate->id,
            'title' => 'Owner lesson',
        ]);
    }

    public function test_company_admin_can_reorder_lessons_on_a_path(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        $first = Lesson::factory()->create([
            'company_id' => $abate->id,
            'title' => 'Inclusive job postings',
        ]);
        $second = Lesson::factory()->create([
            'company_id' => $abate->id,
            'title' => 'Leadership foundations',
        ]);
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

        $this->actingAs($abateAdmin)
            ->from(route('companies.paths.show', [$abate, $path]))
            ->post(route('companies.paths.lessons.reorder', [$abate, $path]), [
                'item_ids' => [
                    LearningPathLesson::query()->where('lesson_id', $second->id)->value('id'),
                    LearningPathLesson::query()->where('lesson_id', $first->id)->value('id'),
                ],
            ])
            ->assertRedirect(route('companies.paths.show', [$abate, $path]));

        $this->assertDatabaseHas('learning_path_lessons', [
            'learning_path_id' => $path->id,
            'lesson_id' => $second->id,
            'position' => 1,
        ]);
        $this->assertDatabaseHas('learning_path_lessons', [
            'learning_path_id' => $path->id,
            'lesson_id' => $first->id,
            'position' => 2,
        ]);

        $this->actingAs($abateAdmin)
            ->get(route('companies.paths.show', [$abate, $path]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('lessons.0.title', 'Leadership foundations')
                ->where('lessons.1.title', 'Inclusive job postings'));

        $this->actingAs($employee)
            ->get(route('companies.paths.show', [$abate, $path]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('lessons.0.title', 'Leadership foundations')
                ->where('lessons.1.title', 'Inclusive job postings'));
    }

    public function test_an_employee_cannot_reorder_path_lessons(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        $first = Lesson::factory()->create([
            'company_id' => $abate->id,
            'title' => 'Site rules',
        ]);
        $second = Lesson::factory()->create([
            'company_id' => $abate->id,
            'title' => 'Ladder video',
        ]);
        $path = LearningPath::factory()->create([
            'company_id' => $abate->id,
            'title' => 'New worker path',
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
            ->post(route('companies.paths.lessons.reorder', [$abate, $path]), [
                'item_ids' => [
                    LearningPathLesson::query()->where('lesson_id', $second->id)->value('id'),
                    LearningPathLesson::query()->where('lesson_id', $first->id)->value('id'),
                ],
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('learning_path_lessons', [
            'learning_path_id' => $path->id,
            'lesson_id' => $first->id,
            'position' => 1,
        ]);
    }

    public function test_another_company_cannot_reorder_path_lessons(): void
    {
        [$abate, $harbour, $abateAdmin] = $this->twoCompanies();
        $harbourAdmin = User::query()->where('email', 'harbour-admin@example.com')->firstOrFail();
        $first = Lesson::factory()->create([
            'company_id' => $abate->id,
            'title' => 'Site rules',
        ]);
        $second = Lesson::factory()->create([
            'company_id' => $abate->id,
            'title' => 'Ladder video',
        ]);
        $path = LearningPath::factory()->create([
            'company_id' => $abate->id,
            'title' => 'New worker path',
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

        $this->actingAs($harbourAdmin)
            ->post(route('companies.paths.lessons.reorder', [$abate, $path]), [
                'item_ids' => [
                    LearningPathLesson::query()->where('lesson_id', $second->id)->value('id'),
                    LearningPathLesson::query()->where('lesson_id', $first->id)->value('id'),
                ],
            ])
            ->assertNotFound();

        $this->actingAs($abateAdmin)
            ->post(route('companies.paths.lessons.reorder', [$harbour, $path]), [
                'item_ids' => [
                    LearningPathLesson::query()->where('lesson_id', $second->id)->value('id'),
                    LearningPathLesson::query()->where('lesson_id', $first->id)->value('id'),
                ],
            ])
            ->assertNotFound();

        $this->assertDatabaseHas('learning_path_lessons', [
            'learning_path_id' => $path->id,
            'lesson_id' => $first->id,
            'position' => 1,
        ]);
    }

    public function test_a_path_can_hold_several_lessons_of_the_same_type(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();

        $first = Lesson::factory()->create([
            'company_id' => $abate->id,
            'title' => 'Site rules',
        ]);
        $second = Lesson::factory()->create([
            'company_id' => $abate->id,
            'title' => 'Ladder checks',
        ]);
        $third = Lesson::factory()->create([
            'company_id' => $abate->id,
            'title' => 'Spotter duties',
        ]);

        $this->actingAs($abateAdmin)
            ->post(route('companies.paths.store', $abate), [
                'title' => 'Text path',
                'deadline_days' => 7,
            ])
            ->assertRedirect();

        $path = LearningPath::query()->where('title', 'Text path')->firstOrFail();

        foreach ([$first, $second, $third] as $lesson) {
            $this->actingAs($abateAdmin)
                ->post(route('companies.paths.lessons.store', [$abate, $path]), [
                    'lesson_id' => $lesson->id,
                ])
                ->assertRedirect();
        }

        $this->actingAs($abateAdmin)
            ->get(route('companies.paths.show', [$abate, $path]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('lessons', 3)
                ->where('lessons.0.title', 'Site rules')
                ->where('lessons.1.title', 'Ladder checks')
                ->where('lessons.2.title', 'Spotter duties')
                ->has('availableLessons', 0));
    }

    public function test_lessons_list_shows_each_learning_path_a_lesson_is_in(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();

        $lesson = Lesson::factory()->create([
            'company_id' => $abate->id,
            'title' => 'Shared lesson',
        ]);
        Lesson::factory()->create([
            'company_id' => $abate->id,
            'title' => 'Unused lesson',
        ]);
        $firstPath = LearningPath::factory()->create([
            'company_id' => $abate->id,
            'title' => 'Ladder path',
        ]);
        $secondPath = LearningPath::factory()->create([
            'company_id' => $abate->id,
            'title' => 'New worker path',
        ]);

        LearningPathLesson::factory()->create([
            'company_id' => $abate->id,
            'learning_path_id' => $secondPath->id,
            'lesson_id' => $lesson->id,
            'position' => 1,
        ]);
        LearningPathLesson::factory()->create([
            'company_id' => $abate->id,
            'learning_path_id' => $firstPath->id,
            'lesson_id' => $lesson->id,
            'position' => 1,
        ]);

        $this->actingAs($abateAdmin)
            ->get(route('companies.lessons.index', $abate))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('lessons.0.title', 'Shared lesson')
                ->where('lessons.0.paths', ['Ladder path', 'New worker path'])
                ->where('lessons.1.title', 'Unused lesson')
                ->where('lessons.1.paths', []));
    }

    public function test_admin_can_choose_where_a_lesson_goes_in_a_path(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();

        $first = Lesson::factory()->create([
            'company_id' => $abate->id,
            'title' => 'Site rules',
        ]);
        $second = Lesson::factory()->create([
            'company_id' => $abate->id,
            'title' => 'Ladder checks',
        ]);
        $inserted = Lesson::factory()->create([
            'company_id' => $abate->id,
            'title' => 'Spotter duties',
        ]);
        $extra = Lesson::factory()->create([
            'company_id' => $abate->id,
            'title' => 'Harness check',
        ]);

        $this->actingAs($abateAdmin)
            ->post(route('companies.paths.store', $abate), [
                'title' => 'Ordered path',
                'deadline_days' => 7,
            ])
            ->assertRedirect();

        $path = LearningPath::query()->where('title', 'Ordered path')->firstOrFail();

        foreach ([$first, $second] as $lesson) {
            $this->actingAs($abateAdmin)
                ->post(route('companies.paths.lessons.store', [$abate, $path]), [
                    'lesson_id' => $lesson->id,
                ])
                ->assertRedirect();
        }

        $this->actingAs($abateAdmin)
            ->post(route('companies.paths.lessons.store', [$abate, $path]), [
                'lesson_id' => $inserted->id,
                'position' => 2,
            ])
            ->assertRedirect(route('companies.lessons.show', [
                'company' => $abate,
                'lesson' => $inserted->id,
                'path' => $path->id,
            ]));

        $this->assertDatabaseHas('learning_path_lessons', [
            'learning_path_id' => $path->id,
            'lesson_id' => $first->id,
            'position' => 1,
        ]);
        $this->assertDatabaseHas('learning_path_lessons', [
            'learning_path_id' => $path->id,
            'lesson_id' => $inserted->id,
            'position' => 2,
        ]);
        $this->assertDatabaseHas('learning_path_lessons', [
            'learning_path_id' => $path->id,
            'lesson_id' => $second->id,
            'position' => 3,
        ]);

        $this->actingAs($abateAdmin)
            ->get(route('companies.lessons.show', [
                'company' => $abate,
                'lesson' => $inserted->id,
                'path' => $path->id,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('returnPath.id', $path->id)
                ->where('returnPath.title', 'Ordered path'));

        $this->actingAs($abateAdmin)
            ->post(route('companies.paths.lessons.store', [$abate, $path]), [
                'lesson_id' => $extra->id,
                'position' => 9,
            ])
            ->assertSessionHasErrors('position');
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

    public function test_admin_can_add_a_subsection_title_and_section_break_without_changing_progress(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        $lesson = Lesson::factory()->create([
            'company_id' => $abate->id,
            'title' => 'Site rules',
            'type' => Lesson::TYPE_TEXT,
        ]);
        $path = LearningPath::factory()->create([
            'company_id' => $abate->id,
            'title' => 'New worker path',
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

        $this->actingAs($abateAdmin)
            ->post(route('companies.paths.markers.store', [$abate, $path]), [
                'kind' => 'heading',
                'title' => 'Before you start',
                'position' => 1,
            ])
            ->assertRedirect();

        $this->actingAs($abateAdmin)
            ->post(route('companies.paths.markers.store', [$abate, $path]), [
                'kind' => 'break',
                'position' => 3,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('learning_path_lessons', [
            'learning_path_id' => $path->id,
            'kind' => 'heading',
            'title' => 'Before you start',
            'position' => 1,
            'lesson_id' => null,
        ]);
        $this->assertDatabaseHas('learning_path_lessons', [
            'learning_path_id' => $path->id,
            'lesson_id' => $lesson->id,
            'position' => 2,
        ]);
        $this->assertDatabaseHas('learning_path_lessons', [
            'learning_path_id' => $path->id,
            'kind' => 'break',
            'position' => 3,
        ]);

        $this->actingAs($employee)
            ->get(route('companies.paths.show', [$abate, $path]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('lessons', 3)
                ->where('lessons.0.kind', 'heading')
                ->where('lessons.0.title', 'Before you start')
                ->where('lessons.1.kind', 'lesson')
                ->where('lessons.1.lesson_number', 1)
                ->where('lessons.2.kind', 'break')
                ->where('progress.total', 1)
                ->where('progress.done', 0));

        $headingId = LearningPathLesson::query()
            ->where('learning_path_id', $path->id)
            ->where('kind', 'heading')
            ->value('id');
        $breakId = LearningPathLesson::query()
            ->where('learning_path_id', $path->id)
            ->where('kind', 'break')
            ->value('id');

        $this->actingAs($abateAdmin)
            ->post(route('companies.paths.markers.update', [$abate, $path, $headingId]), [
                'title' => 'Start here',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('learning_path_lessons', [
            'id' => $headingId,
            'title' => 'Start here',
        ]);

        $this->actingAs($abateAdmin)
            ->delete(route('companies.paths.markers.destroy', [$abate, $path, $breakId]))
            ->assertRedirect();

        $this->assertDatabaseMissing('learning_path_lessons', [
            'id' => $breakId,
        ]);
        $this->assertDatabaseHas('learning_path_lessons', [
            'learning_path_id' => $path->id,
            'lesson_id' => $lesson->id,
            'position' => 2,
        ]);

        $this->actingAs($employee)
            ->post(route('companies.paths.markers.store', [$abate, $path]), [
                'kind' => 'heading',
                'title' => 'Not allowed',
            ])
            ->assertForbidden();
    }
}

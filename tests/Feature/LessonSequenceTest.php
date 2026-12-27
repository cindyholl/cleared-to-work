<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Company;
use App\Models\LearningPath;
use App\Models\LearningPathLesson;
use App\Models\LearningPathModule;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LessonSequenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_learner_cannot_open_a_later_lesson_before_the_one_before_it(): void
    {
        [$company, $employee, $path, $first, $second] = $this->pathWithTwoLessons();

        $this->actingAs($employee)
            ->get(route('companies.lessons.show', [$company, $second, 'path' => $path->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('sequenceBlocked', true)
                ->where('waitingOn.title', 'Site rules')
                ->where('lesson.body', null));

        $this->actingAs($employee)
            ->post(route('companies.lessons.complete', [$company, $second, 'path' => $path->id]))
            ->assertNotFound();

        $this->assertSame(0, LessonProgress::query()->withoutGlobalScopes()->count());

        $this->actingAs($employee)
            ->post(route('companies.lessons.complete', [$company, $first, 'path' => $path->id]))
            ->assertRedirect();

        $this->actingAs($employee)
            ->get(route('companies.lessons.show', [$company, $second, 'path' => $path->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('sequenceBlocked', false)
                ->where('canComplete', true));
    }

    public function test_learner_can_start_the_second_module_before_the_first(): void
    {
        [$company, $employee, $path, $moduleOneLesson, $moduleTwoFirst, $moduleTwoSecond] = $this->pathWithTwoModules();

        $this->actingAs($employee)
            ->get(route('companies.lessons.show', [$company, $moduleTwoFirst, 'path' => $path->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('sequenceBlocked', false)
                ->where('canComplete', true));

        $this->actingAs($employee)
            ->get(route('companies.lessons.show', [$company, $moduleTwoSecond, 'path' => $path->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('sequenceBlocked', true)
                ->where('waitingOn.title', $moduleTwoFirst->title));

        $this->actingAs($employee)
            ->get(route('companies.paths.show', [$company, $path]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('modules.0.intro.0.lesson_id', $moduleOneLesson->id)
                ->where('modules.0.intro.0.open', true)
                ->where('modules.1.intro.0.open', true)
                ->where('modules.1.intro.1.open', false));
    }

    public function test_company_admin_can_still_open_a_later_lesson(): void
    {
        [$company, , $path, , $second, $admin] = $this->pathWithTwoLessons();

        $this->actingAs($admin)
            ->get(route('companies.lessons.show', [$company, $second, 'path' => $path->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canManage', true)
                ->where('sequenceBlocked', false));
    }

    /**
     * @return array{0: Company, 1: User, 2: LearningPath, 3: Lesson, 4: Lesson, 5: User}
     */
    private function pathWithTwoLessons(): array
    {
        [$company, $admin, $employee] = $this->companyPeople();
        $first = Lesson::factory()->create([
            'company_id' => $company->id,
            'title' => 'Site rules',
        ]);
        $second = Lesson::factory()->create([
            'company_id' => $company->id,
            'title' => 'Ladder video',
        ]);
        $path = LearningPath::factory()->create([
            'company_id' => $company->id,
            'title' => 'New worker path',
        ]);

        foreach ([$first, $second] as $index => $lesson) {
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

        return [$company, $employee, $path, $first, $second, $admin];
    }

    /**
     * @return array{0: Company, 1: User, 2: LearningPath, 3: Lesson, 4: Lesson, 5: Lesson}
     */
    private function pathWithTwoModules(): array
    {
        [$company, $admin, $employee] = $this->companyPeople();
        $path = LearningPath::factory()->create([
            'company_id' => $company->id,
            'title' => 'Ontario Starter Path',
            'is_starter' => true,
        ]);
        $moduleOne = LearningPathModule::query()->create([
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'title' => 'Start here',
            'position' => 1,
        ]);
        $moduleTwo = LearningPathModule::query()->create([
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'title' => 'Awareness',
            'position' => 2,
        ]);
        $moduleOneLesson = Lesson::factory()->create([
            'company_id' => $company->id,
            'title' => 'Welcome',
        ]);
        $moduleTwoFirst = Lesson::factory()->create([
            'company_id' => $company->id,
            'title' => 'The saw',
        ]);
        $moduleTwoSecond = Lesson::factory()->create([
            'company_id' => $company->id,
            'title' => 'Say no',
        ]);

        foreach ([
            [$moduleOneLesson, $moduleOne, 1],
            [$moduleTwoFirst, $moduleTwo, 2],
            [$moduleTwoSecond, $moduleTwo, 3],
        ] as [$lesson, $module, $position]) {
            LearningPathLesson::factory()->create([
                'company_id' => $company->id,
                'learning_path_id' => $path->id,
                'learning_path_module_id' => $module->id,
                'lesson_id' => $lesson->id,
                'position' => $position,
            ]);
        }

        Assignment::factory()->create([
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'user_id' => $employee->id,
            'assigned_by' => $admin->id,
        ]);

        return [$company, $employee, $path, $moduleOneLesson, $moduleTwoFirst, $moduleTwoSecond];
    }

    /**
     * @return array{0: Company, 1: User, 2: User}
     */
    private function companyPeople(): array
    {
        $company = Company::factory()->create([
            'name' => 'Abate and Associates',
            'subdomain' => 'abate',
        ]);
        $admin = User::factory()->create();
        $employee = User::factory()->create();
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
}

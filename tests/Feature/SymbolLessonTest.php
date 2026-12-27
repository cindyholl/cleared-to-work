<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Company;
use App\Models\LearningPath;
use App\Models\Lesson;
use App\Models\Membership;
use App\Models\StarterLesson;
use App\Models\StarterPathItem;
use App\Models\StarterPathModule;
use App\Models\User;
use App\Support\StarterPathSync;
use App\Support\SymbolLesson;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SymbolLessonTest extends TestCase
{
    use RefreshDatabase;

    public function test_symbol_lesson_shows_cards_and_continue_opens_the_quiz(): void
    {
        [$company, $admin, $owner, $employee] = $this->people();
        $module = StarterPathModule::query()->create([
            'starter_path_id' => StarterPathSync::path()->id,
            'title' => 'Module 1',
            'position' => 1,
        ]);

        $symbols = StarterLesson::query()->create([
            'title' => SymbolLesson::TITLE,
            'type' => Lesson::TYPE_TEXT,
            'body' => '<p>These are the warning symbols.</p>',
            'content_version' => 1,
        ]);
        $quiz = StarterLesson::query()->create([
            'title' => 'Read the Label',
            'type' => Lesson::TYPE_QUIZ,
            'content_version' => 1,
        ]);

        foreach ([$symbols, $quiz] as $index => $lesson) {
            StarterPathItem::query()->create([
                'starter_path_id' => StarterPathSync::path()->id,
                'starter_path_module_id' => $module->id,
                'starter_lesson_id' => $lesson->id,
                'kind' => StarterPathItem::KIND_LESSON,
                'position' => $index + 1,
            ]);
        }

        $this->actingAs($owner)
            ->get(route('starter-path.lessons.show', $symbols))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('lesson.symbols.cards.0.alt', 'Flame symbol')
                ->where('lesson.symbols.cards.8.title', 'Biohazard')
                ->where('lesson.symbols.note', "Not sure what's in it? Don't use it. Ask your supervisor first."));

        $this->actingAs($owner)
            ->post(route('starter-path.lessons.body', $symbols), [
                'title' => SymbolLesson::TITLE,
                'body' => '<p>Changed</p>',
            ])
            ->assertNotFound();

        $this->actingAs($owner)->post(route('starter-path.send'))->assertRedirect();

        $companySymbols = Lesson::query()
            ->where('company_id', $company->id)
            ->where('starter_lesson_id', $symbols->id)
            ->firstOrFail();
        $companyQuiz = Lesson::query()
            ->where('company_id', $company->id)
            ->where('starter_lesson_id', $quiz->id)
            ->firstOrFail();
        $path = LearningPath::query()
            ->where('company_id', $company->id)
            ->where('title', StarterPathSync::TITLE)
            ->firstOrFail();

        $this->assertFalse($companySymbols->companyCanEditStarterText());

        $this->actingAs($admin)
            ->post(route('companies.lessons.body.update', [$company, $companySymbols]), [
                'body' => '<p>Company wording</p>',
            ])
            ->assertNotFound();

        $assignment = Assignment::query()->create([
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'user_id' => $employee->id,
            'assigned_by' => $admin->id,
        ]);

        $this->actingAs($employee)
            ->get(route('companies.lessons.show', [$company, $companySymbols, 'path' => $path->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('lesson.symbols.cards.0.src', '/lesson-symbols/flame.svg')
                ->where('canEditStarterText', false));

        $this->actingAs($employee)
            ->post(route('companies.lessons.complete', [$company, $companySymbols, 'path' => $assignment->learning_path_id]))
            ->assertRedirect(route('companies.lessons.show', [$company, $companyQuiz, 'path' => $path->id]));

        $this->assertDatabaseHas('lesson_progress', [
            'assignment_id' => $assignment->id,
            'lesson_id' => $companySymbols->id,
            'status' => 'completed',
        ]);
    }

    /**
     * @return array{0: Company, 1: User, 2: User, 3: User}
     */
    private function people(): array
    {
        $company = Company::factory()->create([
            'name' => 'Abate',
            'subdomain' => 'abate',
            'billing_status' => Company::BILLING_CURRENT,
            'paid_seats' => 5,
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
}

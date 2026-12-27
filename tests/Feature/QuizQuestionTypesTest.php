<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Company;
use App\Models\LearningPath;
use App\Models\Lesson;
use App\Models\LessonQuizQuestion;
use App\Models\Membership;
use App\Models\StarterLesson;
use App\Models\StarterPathModule;
use App\Models\StarterQuizQuestion;
use App\Models\User;
use App\Support\StarterPathSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class QuizQuestionTypesTest extends TestCase
{
    use RefreshDatabase;

    public function test_order_and_photo_questions_save_sync_and_grade(): void
    {
        Storage::fake('local');
        [$company, $admin, $owner, $employee] = $this->people();
        $module = $this->starterModule();

        $this->actingAs($owner)
            ->post(route('starter-path.lessons.store'), [
                'title' => 'Say No the Right Way',
                'type' => Lesson::TYPE_QUIZ,
                'module_id' => $module->id,
            ])
            ->assertRedirect();

        $quiz = StarterLesson::query()->where('title', 'Say No the Right Way')->firstOrFail();
        $photo = UploadedFile::fake()->image('loading-area.jpg', 800, 600);

        $this->actingAs($owner)
            ->post(route('starter-path.lessons.quiz', $quiz), [
                'questions' => [
                    [
                        'kind' => 'order',
                        'prompt' => 'Put the refusal in order.',
                        'choices' => [
                            'Tell your supervisor right away that you are refusing, and why',
                            'Wait somewhere safe, close by',
                        ],
                        'feedback' => 'Not quite. The first step is always to tell your supervisor. Try again.',
                    ],
                    [
                        'kind' => 'spots',
                        'prompt' => 'Find the hazards.',
                        'image' => $photo,
                        'spots' => [
                            [
                                'x' => 20,
                                'y' => 30,
                                'label' => 'A cord across the walkway',
                                'feedback' => 'Someone could trip. Move it, or tell your supervisor.',
                            ],
                        ],
                    ],
                    [
                        'kind' => 'choice',
                        'prompt' => 'Who shares responsibility for a safe workplace?',
                        'choices' => ['Employers and workers', 'Only visitors'],
                        'correct_index' => 0,
                    ],
                ],
            ])
            ->assertRedirect();

        $order = StarterQuizQuestion::query()->where('starter_lesson_id', $quiz->id)->where('kind', 'order')->firstOrFail();
        $spots = StarterQuizQuestion::query()->where('starter_lesson_id', $quiz->id)->where('kind', 'spots')->firstOrFail();

        $this->assertSame('Not quite. The first step is always to tell your supervisor. Try again.', $order->feedback);
        $this->assertNotNull($spots->image_path);
        Storage::disk('local')->assertExists($spots->image_path);

        $this->actingAs($owner)
            ->get(route('starter-path.lessons.quiz.image', [$quiz, $spots]))
            ->assertOk();

        $this->actingAs($owner)
            ->post(route('starter-path.send'))
            ->assertRedirect();

        $companyQuiz = Lesson::query()->where('company_id', $company->id)->where('title', 'Say No the Right Way')->firstOrFail();
        $companyOrder = LessonQuizQuestion::query()->where('lesson_id', $companyQuiz->id)->where('kind', 'order')->firstOrFail();
        $companySpots = LessonQuizQuestion::query()->where('lesson_id', $companyQuiz->id)->where('kind', 'spots')->firstOrFail();
        $companyChoice = LessonQuizQuestion::query()->where('lesson_id', $companyQuiz->id)->where('kind', 'choice')->firstOrFail();

        $this->assertSame($order->feedback, $companyOrder->feedback);
        $this->assertSame($spots->spots, $companySpots->spots);
        $this->assertNotNull($companySpots->image_path);
        Storage::disk('local')->assertExists($companySpots->image_path);

        $path = LearningPath::query()->where('company_id', $company->id)->where('title', StarterPathSync::TITLE)->firstOrFail();
        $assignment = Assignment::query()->create([
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'user_id' => $employee->id,
            'assigned_by' => $admin->id,
        ]);

        $this->actingAs($employee)
            ->get(route('companies.lessons.show', [$company, $companyQuiz, 'path' => $path->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('quiz.questions.0.kind', 'order')
                ->where('quiz.questions.0.feedback', $order->feedback)
                ->missing('quiz.questions.0.correct_index')
                ->where('quiz.questions.1.kind', 'spots')
                ->where('quiz.questions.1.spots.0.label', 'A cord across the walkway'));

        $this->actingAs($employee)
            ->get(route('companies.lessons.quiz.image', [$company, $companyQuiz, $companySpots]))
            ->assertOk();

        $this->actingAs($employee)
            ->post(route('companies.lessons.quiz.submit', [$company, $companyQuiz, 'path' => $assignment->learning_path_id]), [
                'answers' => [
                    $companyOrder->id => '1,0',
                    $companySpots->id => '0',
                    $companyChoice->id => 0,
                ],
            ])
            ->assertRedirect();

        $this->assertDatabaseMissing('lesson_progress', [
            'assignment_id' => $assignment->id,
            'lesson_id' => $companyQuiz->id,
        ]);

        $this->actingAs($employee)
            ->post(route('companies.lessons.quiz.submit', [$company, $companyQuiz, 'path' => $assignment->learning_path_id]), [
                'answers' => [
                    $companyOrder->id => '0,1',
                    $companySpots->id => '0',
                    $companyChoice->id => 0,
                ],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('lesson_progress', [
            'assignment_id' => $assignment->id,
            'lesson_id' => $companyQuiz->id,
            'score' => 100,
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

    private function starterModule(): StarterPathModule
    {
        $path = StarterPathSync::path();

        return StarterPathModule::query()->create([
            'starter_path_id' => $path->id,
            'title' => 'Module 1',
            'position' => 1,
        ]);
    }
}

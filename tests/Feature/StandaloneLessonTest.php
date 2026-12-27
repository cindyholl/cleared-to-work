<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Company;
use App\Models\LearningPath;
use App\Models\LearningPathLesson;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\LessonQuizProgress;
use App\Models\LessonQuizQuestion;
use App\Models\Membership;
use App\Models\PolicySignoff;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StandaloneLessonTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_admin_can_add_quiz_and_policy_lessons(): void
    {
        [$abate, , $admin] = $this->twoCompanies();

        $this->actingAs($admin)
            ->post(route('companies.lessons.store', $abate), [
                'title' => 'Site quiz',
                'type' => Lesson::TYPE_QUIZ,
            ])
            ->assertRedirect();

        $this->actingAs($admin)
            ->post(route('companies.lessons.store', $abate), [
                'title' => 'Site policy',
                'type' => Lesson::TYPE_POLICY,
                'body' => '<p>Follow the site rules.</p>',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('lessons', [
            'company_id' => $abate->id,
            'title' => 'Site quiz',
            'type' => Lesson::TYPE_QUIZ,
        ]);
        $this->assertDatabaseHas('lessons', [
            'company_id' => $abate->id,
            'title' => 'Site policy',
            'type' => Lesson::TYPE_POLICY,
        ]);
    }

    public function test_text_lessons_keep_plain_wording_until_edited_and_sanitize_html(): void
    {
        [$abate, , $admin, $employee] = $this->twoCompanies();

        $this->actingAs($admin)
            ->post(route('companies.lessons.store', $abate), [
                'title' => 'Site rules',
                'type' => Lesson::TYPE_TEXT,
                'body' => 'Wear the required safety gear.',
            ])
            ->assertRedirect();

        $lesson = Lesson::query()->where('title', 'Site rules')->firstOrFail();
        $this->assignLesson($abate, $admin, $employee, $lesson);

        $this->actingAs($employee)
            ->get(route('companies.lessons.show', [$abate, $lesson]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('lesson.body', 'Wear the required safety gear.')
                ->where('lesson.body_html', null)
                ->where('canComplete', true));

        $this->actingAs($admin)
            ->post(route('companies.lessons.body.update', [$abate, $lesson]), [
                'body' => '<p>Wear the required <strong>safety gear</strong>.</p><script>alert(1)</script>',
            ])
            ->assertRedirect();

        $lesson->refresh();
        $this->assertStringContainsString('<strong>safety gear</strong>', (string) $lesson->body);
        $this->assertStringNotContainsString('script', (string) $lesson->body);

        $this->actingAs($employee)
            ->get(route('companies.lessons.show', [$abate, $lesson]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('lesson.body_html', $lesson->body));
    }

    public function test_employee_quiz_hides_answers_and_can_retry_until_eighty_percent(): void
    {
        [$abate, $harbour, $admin, $employee, , $harbourEmployee] = $this->twoCompanies();
        [$lesson, $assignment, $questions] = $this->readyQuiz($abate, $admin, $employee);

        $this->actingAs($employee)
            ->get(route('companies.lessons.show', [$abate, $lesson, 'path' => $assignment->learning_path_id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canComplete', false)
                ->where('quiz.questions.0.prompt', 'Who keeps the workplace safe?')
                ->missing('quiz.questions.0.correct_index')
                ->missing('quiz.questions.1.accepted_answers'));

        $this->actingAs($harbourEmployee)
            ->get(route('companies.lessons.show', [$abate, $lesson]))
            ->assertNotFound();

        $this->actingAs($employee)
            ->from(route('companies.lessons.show', [$abate, $lesson]))
            ->post(route('companies.lessons.quiz.submit', [$abate, $lesson, 'path' => $assignment->learning_path_id]), [
                'answers' => [
                    $questions[0]->id => 1,
                    $questions[1]->id => 'wrong',
                    $questions[2]->id => 1,
                    $questions[3]->id => 4,
                ],
            ])
            ->assertRedirect();

        $this->assertDatabaseMissing('lesson_progress', [
            'assignment_id' => $assignment->id,
            'lesson_id' => $lesson->id,
        ]);
        $this->assertSame(0.0, (float) LessonQuizProgress::query()->firstOrFail()->score);

        $this->actingAs($employee)
            ->post(route('companies.lessons.quiz.submit', [$abate, $lesson, 'path' => $assignment->learning_path_id]), [
                'answers' => [
                    $questions[0]->id => 0,
                    $questions[1]->id => '  SAFETY   gear ',
                    $questions[2]->id => 0,
                    $questions[3]->id => 5,
                ],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('lesson_progress', [
            'assignment_id' => $assignment->id,
            'lesson_id' => $lesson->id,
            'recorded_by' => LessonProgress::RECORDED_BY_QUIZ,
            'score' => 100,
        ]);

        $this->actingAs($admin)
            ->get(route('companies.records.index', $abate))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('rows.0.lessons.0.scorm_score', '100')
                ->where('rows.0.lessons.0.recorded_by', 'Reported by the course'));
    }

    public function test_policy_requires_reaching_the_end_and_a_drawn_signature(): void
    {
        Storage::fake('local');
        [$abate, , $admin, $employee] = $this->twoCompanies();
        [$lesson, $assignment] = $this->readyPolicy($abate, $admin, $employee);
        $signature = $this->signatureDataUrl();

        $this->actingAs($employee)
            ->from(route('companies.lessons.show', [$abate, $lesson]))
            ->post(route('companies.lessons.policy.sign', [$abate, $lesson, 'path' => $assignment->learning_path_id]), [
                'signature' => $signature,
            ])
            ->assertSessionHasErrors('signature');

        $this->actingAs($employee)
            ->post(route('companies.lessons.policy.read', [$abate, $lesson, 'path' => $assignment->learning_path_id]))
            ->assertRedirect();

        $this->actingAs($employee)
            ->post(route('companies.lessons.policy.sign', [$abate, $lesson, 'path' => $assignment->learning_path_id]), [
                'signature' => $signature,
            ])
            ->assertRedirect();

        $signoff = PolicySignoff::query()->firstOrFail();
        $this->assertSame($employee->name, $signoff->signed_name);
        $this->assertNotNull($signoff->signed_at);
        $this->assertTrue(Storage::disk('local')->exists((string) $signoff->signature_path));
        $this->assertDatabaseHas('lesson_progress', [
            'assignment_id' => $assignment->id,
            'lesson_id' => $lesson->id,
            'recorded_by' => LessonProgress::RECORDED_BY_POLICY,
        ]);

        $this->actingAs($employee)
            ->get(route('companies.policy-signoffs.signature', [$abate, $signoff]))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        $this->actingAs($admin)
            ->get(route('companies.records.index', $abate))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('rows.0.lessons.0.recorded_by', 'Signed by the employee')
                ->where('rows.0.lessons.0.policy_signed_name', $employee->name)
                ->where('rows.0.lessons.0.policy_signature_url', route('companies.policy-signoffs.signature', [$abate, $signoff])));

        $this->actingAs($admin)
            ->post(route('companies.assignments.lessons.reset-progress', [$abate, $assignment, $lesson]))
            ->assertRedirect();

        $this->assertDatabaseMissing('lesson_progress', [
            'assignment_id' => $assignment->id,
            'lesson_id' => $lesson->id,
        ]);
        $this->assertDatabaseMissing('policy_signoffs', [
            'assignment_id' => $assignment->id,
            'lesson_id' => $lesson->id,
        ]);
        $this->assertFalse(Storage::disk('local')->exists((string) $signoff->signature_path));
    }

    public function test_progress_reset_clears_quiz_attempts(): void
    {
        [$abate, , $admin, $employee] = $this->twoCompanies();
        [$lesson, $assignment, $questions] = $this->readyQuiz($abate, $admin, $employee);

        $this->actingAs($employee)
            ->post(route('companies.lessons.quiz.submit', [$abate, $lesson, 'path' => $assignment->learning_path_id]), [
                'answers' => [
                    $questions[0]->id => 0,
                    $questions[1]->id => 'safety gear',
                    $questions[2]->id => 0,
                    $questions[3]->id => 2,
                ],
            ]);

        $this->actingAs($admin)
            ->post(route('companies.assignments.reset-progress', [$abate, $assignment]))
            ->assertRedirect();

        $this->assertDatabaseMissing('lesson_quiz_progress', [
            'assignment_id' => $assignment->id,
            'lesson_id' => $lesson->id,
        ]);
        $this->assertDatabaseMissing('lesson_progress', [
            'assignment_id' => $assignment->id,
            'lesson_id' => $lesson->id,
        ]);
    }

    /**
     * @return array{0: Lesson, 1: Assignment, 2: list<LessonQuizQuestion>}
     */
    private function readyQuiz(Company $company, User $admin, User $employee): array
    {
        $this->actingAs($admin)
            ->post(route('companies.lessons.store', $company), [
                'title' => 'Site quiz',
                'type' => Lesson::TYPE_QUIZ,
            ]);

        $lesson = Lesson::query()->where('title', 'Site quiz')->firstOrFail();

        $this->actingAs($admin)
            ->post(route('companies.lessons.quiz.save', [$company, $lesson]), [
                'questions' => [
                    [
                        'kind' => 'choice',
                        'prompt' => 'Who keeps the workplace safe?',
                        'choices' => ['The employer and the worker', 'Nobody'],
                        'correct_index' => 0,
                    ],
                    [
                        'kind' => 'blank',
                        'prompt' => 'What must be worn?',
                        'accepted_answers' => ['safety gear'],
                    ],
                    [
                        'kind' => 'true_false',
                        'prompt' => 'Workers can refuse unsafe work.',
                        'correct_index' => 0,
                    ],
                    [
                        'kind' => 'rating',
                        'prompt' => 'How clear was this lesson?',
                    ],
                ],
            ])
            ->assertRedirect();

        $assignment = $this->assignLesson($company, $admin, $employee, $lesson);
        $questions = LessonQuizQuestion::query()
            ->where('lesson_id', $lesson->id)
            ->orderBy('position')
            ->get()
            ->all();

        return [$lesson->fresh(), $assignment, $questions];
    }

    /**
     * @return array{0: Lesson, 1: Assignment}
     */
    private function readyPolicy(Company $company, User $admin, User $employee): array
    {
        $this->actingAs($admin)
            ->post(route('companies.lessons.store', $company), [
                'title' => 'Site policy',
                'type' => Lesson::TYPE_POLICY,
                'body' => '<p>Follow the site rules before starting work.</p>',
            ]);

        $lesson = Lesson::query()->where('title', 'Site policy')->firstOrFail();

        return [$lesson, $this->assignLesson($company, $admin, $employee, $lesson)];
    }

    private function assignLesson(Company $company, User $admin, User $employee, Lesson $lesson): Assignment
    {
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

        return Assignment::factory()->create([
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'user_id' => $employee->id,
            'assigned_by' => $admin->id,
        ]);
    }

    private function signatureDataUrl(): string
    {
        $image = imagecreatetruecolor(240, 80);
        $white = imagecolorallocate($image, 255, 255, 255);
        $ink = imagecolorallocate($image, 17, 24, 39);
        imagefilledrectangle($image, 0, 0, 239, 79, $white);
        imageline($image, 20, 50, 200, 30, $ink);
        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();
        imagedestroy($image);

        return 'data:image/png;base64,'.base64_encode($png);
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
        $employee = User::factory()->create(['name' => 'Abate Employee']);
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

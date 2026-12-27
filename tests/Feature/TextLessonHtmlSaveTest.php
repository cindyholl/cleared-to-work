<?php

namespace Tests\Feature;

use App\Models\Lesson;
use App\Models\StarterLesson;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TextLessonHtmlSaveTest extends TestCase
{
    use RefreshDatabase;

    public function test_starter_text_lesson_keeps_designed_html_and_uses_its_title(): void
    {
        $owner = User::factory()->create(['is_platform_owner' => true]);
        $lesson = StarterLesson::query()->create([
            'title' => 'Old form title',
            'type' => Lesson::TYPE_TEXT,
            'body' => '<p>Save these numbers.</p>',
            'content_version' => 1,
        ]);

        $html = <<<'HTML'
<!DOCTYPE html>
<html lang="en-CA">
<head>
<title>Who Do You Call? Numbers to Save | Cleared To Work</title>
<style>.ctw{background:#fff}.ctw .tel{display:flex}</style>
</head>
<body>
<div class="ctw">
<h1>Who do you call? Numbers to save</h1>
<main><a class="tel" href="tel:911">Call 911</a></main>
</div>
</body>
</html>
HTML;

        $this->actingAs($owner)
            ->from(route('starter-path.lessons.show', $lesson))
            ->post(route('starter-path.lessons.body', $lesson), [
                'title' => 'Old form title',
                'body' => $html,
                'hide_title' => '1',
            ])
            ->assertRedirect(route('starter-path.lessons.show', $lesson));

        $lesson->refresh();

        $this->assertSame('Who Do You Call? Numbers to Save', $lesson->title);
        $this->assertTrue($lesson->hide_title);
        $this->assertStringContainsString('<style>', (string) $lesson->body);
        $this->assertStringContainsString('href="tel:911"', (string) $lesson->body);
        $this->assertStringContainsString('<title>Who Do You Call? Numbers to Save</title>', (string) $lesson->body);

        $this->actingAs($owner)
            ->get(route('starter-path.lessons.show', $lesson))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('lesson.title', 'Who Do You Call? Numbers to Save')
                ->where('lesson.hide_title', true)
                ->where('lesson.body_html', fn (string $preview) => str_starts_with($preview, '<!DOCTYPE html>')
                    && str_contains($preview, 'href="tel:911"')));
    }
}

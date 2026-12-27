<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TrainingOutlineTest extends TestCase
{
    use RefreshDatabase;

    public function test_outline_pages_stay_hidden_until_training_is_turned_on(): void
    {
        $this->get(route('training.outline', 'whmis-basics'))
            ->assertNotFound();

        $this->get(route('sitemap'))
            ->assertOk()
            ->assertDontSee(route('training.outline', 'whmis-basics'), false);
    }

    public function test_each_course_has_an_outline_page_marked_coming_soon(): void
    {
        config(['site.show_included_training' => true]);

        $courses = array_values(config('training.courses'));

        foreach ($courses as $index => $course) {
            $next = $courses[$index + 1] ?? null;

            $this->get(route('training.outline', $course['slug']))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('training/outline')
                    ->where('course.slug', $course['slug'])
                    ->where('course.title', $course['title'])
                    ->where('course.text', $course['text'])
                    ->where('course.time', $course['time'])
                    ->where('nextCourse', $next === null ? null : [
                        'slug' => $next['slug'],
                        'title' => $next['title'],
                    ]));
        }

        $copy = file_get_contents(resource_path('js/pages/training/outline.tsx'));

        $this->assertNotFalse($copy);
        $this->assertStringContainsString('className="course-number"', $copy);
        $this->assertStringContainsString('<span>{course.title}</span>', $copy);
        $this->assertStringContainsString('className="course-meta"', $copy);
        $this->assertStringContainsString('Course objectives', $copy);
        $this->assertStringContainsString('for the whole course', $copy);
        $this->assertStringContainsString('{course.time}', $copy);
        $this->assertStringContainsString('<Clock aria-hidden="true" />', $copy);
        $this->assertStringContainsString('Course outline', $copy);
        $this->assertStringContainsString('Back to training', $copy);
        $this->assertStringContainsString('Next training', $copy);
        $this->assertStringContainsString('Start with a 7 day free trial.', $copy);
        $this->assertStringContainsString('Start free trial', $copy);
        $this->assertStringContainsString("href: '/#training', label: 'Training'", $copy);
        $this->assertStringContainsString("href: '/#features', label: 'Features'", $copy);
        $this->assertStringContainsString("href: '/#how', label: 'How it works'", $copy);
        $this->assertStringContainsString("href: '/#about', label: 'About'", $copy);
        $this->assertStringContainsString("href: '/#pricing', label: 'Pricing'", $copy);
        $this->assertStringContainsString("href: '/#contact', label: 'Contact'", $copy);
        $this->assertStringContainsString('Coming soon', $copy);
        $this->assertStringContainsString('The full outline for this course is coming soon.', $copy);
        $this->assertStringContainsString('Play the 20 second sample beside each story.', $copy);
        $this->assertStringContainsString('20 seconds', $copy);
        $this->assertStringContainsString('course.experience', $copy);
        $this->assertStringNotContainsString('listen when it is safe', $copy);
        $this->assertStringNotContainsString('finish the lesson', $copy);
        $this->assertStringContainsString('Four parts, with audio stories, reading, and short quizzes.', $copy);
        $this->assertStringNotContainsString('Hear a short sample', $copy);
        $this->assertStringContainsString('Employers can still add their own workplace details', $copy);
        $this->assertStringNotContainsString('government approved', $copy);
        $this->assertStringNotContainsString('certified', $copy);
        $this->assertStringNotContainsString('guarantee compliance', $copy);
        $this->assertStringNotContainsString('guarantees compliance', $copy);
    }

    public function test_worker_awareness_page_includes_the_course_outline_and_samples(): void
    {
        config(['site.show_included_training' => true]);

        $this->get(route('training.outline', 'worker-health-and-safety-awareness'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('training/outline')
                ->where('course.outline.0.title', 'Part 1: Just be careful')
                ->where('course.outline.0.lessons.0.title', 'The Saw and the Harness')
                ->where('course.time', 'About 1 hour')
                ->where('course.outline.0.story', 'A broken saw guard in a cabinet shop, and a scaffold climb with no harness.')
                ->where('course.outline.0.point', 'Report a hazard, and refuse work you believe is unsafe.')
                ->where('course.outline.0.lessons.0.length', 'About 15 minutes')
                ->where('course.text', 'Rights, responsibilities, and common hazards at work.')
                ->where('course.experience.0', 'Four audio stories put you beside the people and the choice they face.')
                ->where('course.objectives.0', 'Explain the worker, employer, and supervisor duties and rights.')
                ->where('course.objectives.4', 'Explain how to refuse unsafe work without being punished for it.')
                ->where('course.objectivesIntro', 'These follow the worker awareness topics in Ontario Regulation 297/13.')
                ->where('course.outline.0.lessons.0.sample_url', route('training.sample', [
                    'worker-health-and-safety-awareness',
                    'saw-and-the-harness',
                ]).'?v='.filemtime(public_path('training-samples/worker-health-and-safety-awareness/saw-and-the-harness.mp3')))
                ->where('course.outline.0.lessons.1.sample_url', null)
                ->where('course.closing', 'The Real Stories and Where to Get Help')
                ->missing('course.samples'));

        $this->get(route('training.sample', [
            'worker-health-and-safety-awareness',
            'saw-and-the-harness',
        ]))
            ->assertOk()
            ->assertHeader('Content-Type', 'audio/mpeg');

        $this->get(route('training.sample', [
            'worker-health-and-safety-awareness',
            'not-a-sample',
        ]))->assertNotFound();

        $this->get(route('training.outline', 'whmis-basics'))
            ->assertOk()
            ->assertSee('WHMIS basics - ClearedToWork', false)
            ->assertSee('labels, hazard symbols and safety data sheets', false)
            ->assertSee('Workers can listen on a phone.', false)
            ->assertSee('Employers still train each person on the products at their own workplace.', false)
            ->assertSee('Workers can listen on a phone, then answer short questions.', false)
            ->assertSee('rel="canonical"', false)
            ->assertSee('application/ld+json', false)
            ->assertInertia(fn (Assert $page) => $page
                ->component('training/outline')
                ->where('course.title', 'WHMIS basics')
                ->where('course.number', 2)
                ->where('course.time', 'About 1.5 hours')
                ->where('course.text', 'Labels, hazard symbols, and safety data sheets.')
                ->where('course.comingSoon', true)
                ->where('course.experience.0', 'Six true stories put you beside the people and the choice they face.')
                ->where('course.experience.1', 'Workers can listen on a phone, then answer short questions. They can read the lessons instead.')
                ->where('course.facts.2.strong', '4 audio stories')
                ->where('course.facts.2.span', 'samples coming soon')
                ->where('course.objectivesIntro', 'These follow the WHMIS training topics in Ontario Regulation 860.')
                ->where('course.objectives.0', 'Read a label, and say what the product could do to you.')
                ->where('course.objectives.5', 'Take the right first steps for a leak, a spill, a splash, or someone who is down.')
                ->where('course.objectivesClose', 'This course teaches how WHMIS works. Employers still need to train each person on the products at their own workplace.')
                ->where('course.outlineLead', 'Four parts, with audio stories, reading, and short quizzes. Audio samples are coming soon.')
                ->where('course.outline.0.title', 'Part 1: What\'s in it?')
                ->where('course.outline.0.lessons.0.title', 'The Drum and the Bottle')
                ->where('course.outline.0.lessons.0.length', 'About 15 minutes')
                ->where('course.outline.0.lessons.0.sample_url', null)
                ->where('course.outline.3.lessons.3.title', 'Take This to Work')
                ->where('course.closingLine', 'Then a sign-off, and a checklist to go through with your supervisor.')
                ->where('nextCourse.slug', 'workplace-violence-and-harassment')
                ->missing('course.samples'));

        $this->get(route('training.outline', 'workplace-violence-and-harassment'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('training/outline')
                ->where('course.title', 'Workplace violence and harassment')
                ->where('course.number', 3)
                ->where('course.time', 'About 1 hour')
                ->where('course.text', 'What it looks like, and how to report it.')
                ->where('course.comingSoon', true)
                ->where('course.experience.0', 'Six true stories put you beside the people and the choice they face.')
                ->where('course.facts.2.strong', '4 audio lessons')
                ->where('course.facts.2.span', 'samples coming soon')
                ->where('course.objectivesIntro', 'These follow the violence and harassment rules in Ontario\'s Occupational Health and Safety Act.')
                ->where('course.objectives.6', 'Know what your employer has to do next, and who to call if nothing happens.')
                ->where('course.objectivesClose', 'This course teaches the general rules. Employers still need to train each person on their own workplace\'s policies and programs.')
                ->where('course.headsUp', 'These are true stories about violence, threats, sexual harassment, and violence at home. In one of them, somebody is killed. You can stop, take a break, or read instead of listening. The story about violence at home can be skipped.')
                ->where('course.outline.0.title', 'Part 1: That\'s just how he is')
                ->where('course.outline.2.lessons.3.kind', 'Reading, can be skipped')
                ->where('course.outline.0.lessons.0.sample_url', null)
                ->where('course.closingLine', 'Then a sign-off, and your own workplace\'s policies to read.')
                ->where('nextCourse.slug', 'accessibility-and-human-rights')
                ->missing('course.samples'));
    }

    public function test_unknown_outline_page_is_not_found(): void
    {
        config(['site.show_included_training' => true]);

        $this->get('/training/not-a-course')->assertNotFound();
    }

    public function test_sitemap_lists_outline_pages_when_training_is_on(): void
    {
        config(['site.show_included_training' => true]);

        $response = $this->get(route('sitemap'))->assertOk();

        foreach (config('training.courses') as $course) {
            $response->assertSee(route('training.outline', $course['slug']), false);
        }
    }
}

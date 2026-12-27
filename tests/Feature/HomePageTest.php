<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HomePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_page_shows_the_public_marketing_copy(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Safety training and WHMIS for Ontario teams - ClearedToWork', false)
            ->assertSee('Audio safety training and WHMIS basics for Ontario construction and trade teams.', false)
            ->assertSee('Cleared to work.', false)
            ->assertSee('WHMIS basics', false)
            ->assertSee('Your crew can listen on a phone, and you keep the record.', false)
            ->assertSee('Your crew gets real stories they can listen to on their phones.', false)
            ->assertSee('Does it work on a phone?', false)
            ->assertSee('rel="canonical"', false)
            ->assertSee('og:url', false)
            ->assertDontSee('noindex', false)
            ->assertSee('application/ld+json', false)
            ->assertInertia(fn (Assert $page) => $page
                ->component('welcome')
                ->where('showIncludedTraining', false));
    }

    public function test_included_training_stays_hidden_until_it_is_turned_on(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('welcome')
                ->where('showIncludedTraining', false));

        config(['site.show_included_training' => true]);

        $this->get(route('home'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('welcome')
                ->where('showIncludedTraining', true));
    }

    public function test_included_training_copy_does_not_claim_approval_or_compliance(): void
    {
        $copy = file_get_contents(resource_path('js/pages/welcome.tsx'));

        $this->assertNotFalse($copy);
        $this->assertStringContainsString('Ontario Starter Path', $copy);
        $this->assertStringContainsString('including WHMIS basics', $copy);
        $this->assertStringContainsString('Your crew can listen', $copy);
        $this->assertStringContainsString('They can read the lessons instead.', $copy);
        $this->assertStringContainsString('id="how"', $copy);
        $this->assertStringContainsString('How it works', $copy);
        $this->assertStringContainsString('Meet Cindy', $copy);
        $this->assertStringContainsString('id="about"', $copy);
        $this->assertStringContainsString('Hi, I’m Cindy.', $copy);
        $this->assertStringNotContainsString('Holland', $copy);
        $this->assertStringContainsString('/images/about-portrait.webp', $copy);
        $this->assertFileExists(public_path('images/about-portrait.webp'));
        $this->assertStringContainsString('Safety training worth staying awake for.', $copy);
        $this->assertStringContainsString('Watch the video', $copy);
        $this->assertStringContainsString('/videos/home-video-60s.mp4', $copy);
        $this->assertFileExists(public_path('videos/home-video-60s.mp4'));
        $this->assertFileExists(public_path('images/home-video-cover.jpg'));
        $this->assertFileExists(public_path('images/link-preview-1200x630.jpg'));
        $this->assertFileExists(public_path('images/dashboard-records.png'));
        $this->assertStringContainsString('Hear a sample', $copy);
        $this->assertStringContainsString('True stories, not slides', $copy);
        $this->assertStringNotContainsString('while driving', $copy);
        $this->assertStringNotContainsString('while they are driving', $copy);
        $this->assertStringContainsString('Labels, hazard symbols and safety data sheets.', $copy);
        $this->assertStringContainsString('Protective equipment (PPE) basics', $copy);
        $this->assertStringContainsString('View outline', $copy);
        $this->assertStringNotContainsString('Download outline', $copy);
        $this->assertStringNotContainsString('Download course outline', $copy);
        $this->assertStringContainsString('return `/training/${slug}`;', $copy);
        $this->assertStringContainsString('worker-health-and-safety-awareness', $copy);
        $this->assertStringContainsString('About 1.5 hours', $copy);
        $this->assertStringContainsString('About 1 hour', $copy);
        $this->assertStringNotContainsString('About 55 minutes', $copy);
        $this->assertStringNotContainsString('About 60 minutes', $copy);
        $this->assertStringContainsString('Supervisor health and safety awareness', $copy);
        $this->assertStringContainsString('Coming soon', $copy);
        $this->assertStringContainsString('home-faq-grid is-even', $copy);
        $this->assertStringContainsString('What if we don\'t have any training yet?', $copy);
        $this->assertStringContainsString('Is the included training all we need?', $copy);
        $this->assertStringContainsString('Can we start with a free trial?', $copy);
        $this->assertStringContainsString('invites don’t need a paid seat during the trial', $copy);
        $this->assertStringContainsString('SCORM upload is available after you upgrade', $copy);
        $this->assertStringContainsString('YouTube or Vimeo videos', $copy);
        $this->assertStringContainsString('Your work email', $copy);
        $styles = file_get_contents(resource_path('css/home.css'));
        $this->assertNotFalse($styles);
        $this->assertStringContainsString('padding: 28px max(60px, calc((100% - 1240px) / 2));', $styles);
        $this->assertStringContainsString('Start with a 7 day free trial.', $copy);
        $this->assertStringContainsString('Start free trial', $copy);
        $this->assertStringContainsString('Add your own lessons.', $copy);
        $this->assertStringContainsString('/images/dashboard-records.png', $copy);
        $this->assertStringContainsString('Northline Fabrication', $copy);
        $this->assertStringContainsString('Ask Cindy a question', $copy);
        $this->assertStringContainsString('Ask us a question', $copy);
        $this->assertStringContainsString('hello@clearedtowork.ca', $copy);
        $this->assertStringContainsString('Government of Ontario or the WSIB', $copy);
        $this->assertTrue(
            strpos($copy, 'id="video"') < strpos($copy, 'id="training"'),
        );
        $this->assertTrue(
            strpos($copy, 'id="training"') < strpos($copy, 'id="how"'),
        );
        $this->assertTrue(
            strpos($copy, 'id="how"') < strpos($copy, 'id="features"'),
        );
        $this->assertTrue(
            strpos($copy, 'id="about"') < strpos($copy, 'id="pricing"'),
        );
        $this->assertStringNotContainsString('government approved', $copy);
        $this->assertStringNotContainsString('certified', $copy);
        $this->assertStringNotContainsString('guarantee compliance', $copy);
        $this->assertStringNotContainsString('guarantees compliance', $copy);
        $this->assertStringNotContainsString('Client name', $copy);
    }

    public function test_ontario_employer_page_is_hidden_and_sitemap_stays_public(): void
    {
        $this->get(route('ontario-employers'))->assertNotFound();

        $robots = file_get_contents(public_path('robots.txt'));
        $this->assertNotFalse($robots);
        $this->assertStringContainsString('Disallow: /login', $robots);
        $this->assertStringContainsString('Sitemap: https://clearedtowork.ca/sitemap.xml', $robots);

        $this->get(route('sitemap'))
            ->assertOk()
            ->assertHeader('content-type', 'application/xml')
            ->assertSee(route('home'), false)
            ->assertSee(route('signup.create'), false)
            ->assertDontSee(route('ontario-employers'), false)
            ->assertSee(route('privacy'), false)
            ->assertSee(route('terms'), false);

        $home = file_get_contents(resource_path('js/pages/welcome.tsx'));
        $outline = file_get_contents(resource_path('js/pages/training/outline.tsx'));
        $policy = file_get_contents(resource_path('views/policy.blade.php'));
        $this->assertNotFalse($home);
        $this->assertNotFalse($outline);
        $this->assertNotFalse($policy);
        $this->assertStringNotContainsString('/ontario-employers', $home);
        $this->assertStringNotContainsString('/ontario-employers', $outline);
        $this->assertStringNotContainsString('ontario-employers', $policy);
    }

    public function test_privacy_and_terms_pages_are_public(): void
    {
        $this->get(route('privacy'))
            ->assertOk()
            ->assertSee('Privacy policy')
            ->assertSee('Last updated: 25 December 2026')
            ->assertSee('We keep an enquiry record until the enquiry has been answered')
            ->assertSee('Elmira, ON N3B 1V7')
            ->assertDontSee('6 Grosbeak Road')
            ->assertSee(route('terms'), false)
            ->assertDontSee('Draft for review');

        $this->get(route('terms'))
            ->assertOk()
            ->assertSee('Terms of use')
            ->assertSee('Last updated: 25 December 2026')
            ->assertSee('Elmira, ON N3B 1V7')
            ->assertDontSee('6 Grosbeak Road')
            ->assertSee(route('privacy'), false)
            ->assertDontSee('review draft');

        $home = file_get_contents(resource_path('js/pages/welcome.tsx'));
        $this->assertNotFalse($home);
        $this->assertStringContainsString('href="/privacy"', $home);
        $this->assertStringContainsString('href="/terms"', $home);
        $this->assertStringNotContainsString('href="#">Privacy', $home);
    }

    public function test_home_page_offers_company_signup(): void
    {
        $this->get(route('signup.create'))
            ->assertOk()
            ->assertSee('Start your free trial - ClearedToWork', false)
            ->assertSee('Start a 7 day free trial of ClearedToWork.', false)
            ->assertSee('Start your free trial', false);

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('noindex, nofollow', false)
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/register')->assertNotFound();
        $this->post('/register', [
            'name' => 'Test User',
            'email' => 'new@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertNotFound();

        $this->assertGuest();
    }
}

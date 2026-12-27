<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LoginHumanCheckTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_login_page_does_not_ask_for_a_human_check_at_first(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/login')
                ->where('needsHumanCheck', false)
                ->where('humanQuestion', null));
    }

    public function test_a_correct_sign_in_still_works_without_a_human_check(): void
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect();

        $this->assertAuthenticatedAs($user);
    }

    public function test_repeated_failed_sign_ins_require_a_human_check(): void
    {
        $user = User::factory()->create();

        $this->failLogin($user->email);
        $this->failLogin($user->email);
        $this->failLogin($user->email);

        $this->get(route('login'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/login')
                ->where('needsHumanCheck', true)
                ->where('humanQuestion', fn ($question) => is_string($question) && str_starts_with($question, 'What is ')));

        $this->assertGuest();
    }

    public function test_a_correct_password_is_refused_until_the_human_check_is_answered(): void
    {
        $user = User::factory()->create();

        $this->failLogin($user->email);
        $this->failLogin($user->email);
        $this->failLogin($user->email);

        $this->from(route('login'))
            ->post(route('login.store'), [
                'email' => $user->email,
                'password' => 'password',
            ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('human_answer');

        $this->assertGuest();
    }

    public function test_a_wrong_human_check_answer_does_not_sign_the_person_in(): void
    {
        $user = User::factory()->create();

        $this->failLogin($user->email);
        $this->failLogin($user->email);
        $this->failLogin($user->email);

        $this->get(route('login'));

        $this->from(route('login'))
            ->post(route('login.store'), [
                'email' => $user->email,
                'password' => 'password',
                'human_answer' => '0',
            ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('human_answer');

        $this->assertGuest();
    }

    public function test_a_correct_sign_in_works_after_the_human_check_is_answered(): void
    {
        $user = User::factory()->create();

        $this->failLogin($user->email);
        $this->failLogin($user->email);
        $this->failLogin($user->email);

        $this->get(route('login'));
        $answer = session('login_human_answer');

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
            'human_answer' => (string) $answer,
        ])->assertRedirect();

        $this->assertAuthenticatedAs($user);
    }

    public function test_the_five_tries_a_minute_limit_still_applies(): void
    {
        $user = User::factory()->create();

        RateLimiter::increment(md5('login'.implode('|', [$user->email, '127.0.0.1'])), amount: 5);

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertTooManyRequests();

        $this->assertGuest();
    }

    private function failLogin(string $email): void
    {
        $this->from(route('login'))
            ->post(route('login.store'), [
                'email' => $email,
                'password' => 'wrong-password',
            ]);

        $this->assertGuest();
    }
}

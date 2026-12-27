<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class VisitDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_home_visit_is_recorded_with_device_and_referrer(): void
    {
        $this->withHeaders([
            'User-Agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X)',
            'Referer' => 'https://www.google.com/search?q=clearedtowork',
        ])->get(route('home'))->assertOk();

        $this->assertDatabaseHas('visits', [
            'path' => '/',
            'device' => 'phone',
            'referrer' => 'www.google.com',
        ]);
    }

    public function test_computer_visit_without_referrer_is_recorded(): void
    {
        $this->withHeaders([
            'User-Agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7)',
        ])->get(route('home'))->assertOk();

        $this->assertDatabaseHas('visits', [
            'path' => '/',
            'device' => 'computer',
            'referrer' => null,
        ]);
    }

    public function test_dashboard_shows_visit_counts_to_signed_in_users(): void
    {
        Visit::query()->create([
            'path' => '/',
            'device' => 'phone',
            'referrer' => 'www.google.com',
            'visited_at' => now(),
        ]);
        Visit::query()->create([
            'path' => '/login',
            'device' => 'computer',
            'referrer' => null,
            'visited_at' => now(),
        ]);

        $user = User::factory()->platformOwner()->create();

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard')
                ->where('totals.all', 2)
                ->where('devices.phone', 1)
                ->where('devices.computer', 1)
                ->has('pages', 2)
                ->has('referrers', 2));
    }

    public function test_signed_in_dashboard_visits_are_not_counted(): void
    {
        $user = User::factory()->platformOwner()->create();

        $this->actingAs($user)->get(route('dashboard'))->assertOk();

        $this->assertSame(0, Visit::query()->count());
    }
}

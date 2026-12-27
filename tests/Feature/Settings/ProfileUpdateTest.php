<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get(route('profile.edit'));

        $response->assertOk();
    }

    public function test_profile_name_can_be_updated()
    {
        $user = User::factory()->create([
            'email' => 'person@example.com',
        ]);

        $response = $this
            ->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => 'Test User',
                'email' => 'changed@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('person@example.com', $user->email);
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_a_person_cannot_change_their_own_email_on_profile()
    {
        $user = User::factory()->create([
            'email' => 'person@example.com',
        ]);

        $this
            ->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => $user->name,
                'email' => 'Taken@Example.com',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('person@example.com', $user->refresh()->email);
    }

    public function test_email_verification_status_is_unchanged_when_the_name_is_updated()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => 'Test User',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_cannot_delete_their_account()
    {
        $user = User::factory()->create();

        $this
            ->actingAs($user)
            ->delete(route('profile.destroy'), [
                'password' => 'password',
            ])
            ->assertNotFound();

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh());
    }
}

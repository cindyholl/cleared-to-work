<?php

namespace Tests\Feature;

use App\Mail\InvitationMail;
use App\Models\AutomatedEmailSend;
use App\Models\Company;
use App\Models\Invitation;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AutomatedEmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_sent_to_login(): void
    {
        $this->get(route('automated-emails.index'))->assertRedirect(route('login'));
    }

    public function test_company_users_cannot_open_automated_emails(): void
    {
        $company = Company::factory()->create();
        $admin = User::factory()->create();
        Membership::factory()->admin()->create([
            'company_id' => $company->id,
            'user_id' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->get(route('automated-emails.index'))
            ->assertNotFound();
    }

    public function test_platform_owner_sees_the_email_setup_and_a_recorded_send(): void
    {
        $owner = User::factory()->create(['is_platform_owner' => true]);
        $company = Company::factory()->create(['name' => 'Abate and Associates']);
        $invitation = Invitation::factory()->create([
            'company_id' => $company->id,
            'email' => 'new.person@example.com',
        ]);

        Mail::to($invitation->email)->send(new InvitationMail($invitation, 'https://example.com/invitations/token'));

        $this->assertSame(1, AutomatedEmailSend::query()->count());
        $this->assertSame('invitation', AutomatedEmailSend::query()->first()?->kind);
        $this->assertSame('new.person@example.com', AutomatedEmailSend::query()->first()?->recipient);

        $this->actingAs($owner)
            ->get(route('automated-emails.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('automated-emails')
                ->where('emails.0.title', 'Module 1 congratulations')
                ->where('emails.0.template_url', route('automated-emails.template', 'module-1-congrats'))
                ->where('emails.1.title', 'Module 2 congratulations')
                ->where('sends.0.recipient', 'new.person@example.com')
                ->where('sends.0.title', 'Invitation'));

        $this->actingAs($owner)
            ->get(route('automated-emails.template', 'module-1-congrats'))
            ->assertOk()
            ->assertHeader('content-type', 'text/html; charset=UTF-8')
            ->assertSee('You made it through Module 1', false);

        $this->actingAs($owner)
            ->get(route('automated-emails.template', 'invitation'))
            ->assertOk()
            ->assertSee('You are invited to join', false);

        $this->actingAs($owner)
            ->get(route('automated-emails.template', 'not-an-email'))
            ->assertNotFound();
    }

    public function test_company_users_cannot_open_an_email_template(): void
    {
        $company = Company::factory()->create();
        $admin = User::factory()->create();
        Membership::factory()->admin()->create([
            'company_id' => $company->id,
            'user_id' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->get(route('automated-emails.template', 'module-1-congrats'))
            ->assertNotFound();
    }
}

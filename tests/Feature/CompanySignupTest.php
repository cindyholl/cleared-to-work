<?php

namespace Tests\Feature;

use App\Mail\CompanySignedUp;
use App\Models\Company;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CompanySignupTest extends TestCase
{
    use RefreshDatabase;

    public function test_signup_page_is_available(): void
    {
        $this->get(route('signup.create', ['email' => 'pat@example.com']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/company-signup')
                ->where('email', 'pat@example.com'));
    }

    public function test_a_company_can_sign_up_and_open_its_portal(): void
    {
        Mail::fake();

        $this->post(route('signup.store'), [
            'name' => 'Pat Lee',
            'email' => 'pat@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'company' => 'Lee Safety',
            'subdomain' => 'lee-safety',
        ])->assertRedirect(route('companies.show', 'lee-safety'));

        $this->assertAuthenticated();

        $user = User::query()->where('email', 'pat@example.com')->firstOrFail();
        $company = Company::query()->where('subdomain', 'lee-safety')->firstOrFail();

        $this->assertSame('Pat Lee', $user->name);
        $this->assertNotNull($user->email_verified_at);
        $this->assertFalse($user->isPlatformOwner());
        $this->assertSame('Lee Safety', $company->name);
        $this->assertSame('pat@example.com', $company->contact_email);
        $this->assertSame(Company::PLAN_STANDARD, $company->plan);
        $this->assertSame(Company::BILLING_TRIAL, $company->billing_status);
        $this->assertNotNull($company->trial_ends_at);
        $this->assertTrue($company->trial_ends_at->greaterThan(now()->addDays(6)));
        $this->assertSame(0, $company->paid_seats);
        $this->assertDatabaseHas('memberships', [
            'company_id' => $company->id,
            'user_id' => $user->id,
            'role' => Membership::ROLE_ADMIN,
            'is_active' => true,
        ]);

        Mail::assertSent(CompanySignedUp::class, function (CompanySignedUp $mail) use ($company) {
            return $mail->company->is($company)
                && $mail->hasTo('hello@clearedtowork.ca');
        });

        $this->get(route('companies.show', $company))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/show')
                ->where('company.name', 'Lee Safety')
                ->where('canManageTraining', true));
    }

    public function test_signup_rejects_a_taken_email_or_web_address(): void
    {
        User::factory()->create(['email' => 'pat@example.com']);
        Company::factory()->create(['subdomain' => 'lee-safety']);

        $this->from(route('signup.create'))
            ->post(route('signup.store'), [
                'name' => 'Pat Lee',
                'email' => 'pat@example.com',
                'password' => 'password',
                'password_confirmation' => 'password',
                'company' => 'Lee Safety',
                'subdomain' => 'lee-safety',
            ])
            ->assertRedirect(route('signup.create'))
            ->assertSessionHasErrors(['email', 'subdomain']);

        $this->assertGuest();
        $this->assertSame(1, Company::query()->count());
    }

    public function test_signup_rejects_a_reserved_web_address(): void
    {
        $this->from(route('signup.create'))
            ->post(route('signup.store'), [
                'name' => 'Pat Lee',
                'email' => 'pat@example.com',
                'password' => 'password',
                'password_confirmation' => 'password',
                'company' => 'Signup Co',
                'subdomain' => 'signup',
            ])
            ->assertRedirect(route('signup.create'))
            ->assertSessionHasErrors('subdomain');

        $this->assertGuest();
        $this->assertDatabaseMissing('companies', ['subdomain' => 'signup']);
    }

    public function test_a_signed_in_person_is_sent_away_from_signup(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('signup.create'))
            ->assertRedirect();
    }
}

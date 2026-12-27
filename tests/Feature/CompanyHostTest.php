<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompanyHostTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_subdomain_sends_a_guest_to_sign_in_for_that_portal(): void
    {
        Company::factory()->create([
            'name' => 'Abate and Associates',
            'subdomain' => 'abate',
        ]);

        $this->get('https://abate.clearedtowork.ca/')
            ->assertRedirect(route('companies.show', 'abate'));
    }

    public function test_company_subdomain_opens_the_portal_for_a_signed_in_member(): void
    {
        $company = Company::factory()->create([
            'name' => 'Abate and Associates',
            'subdomain' => 'abate',
        ]);
        $admin = User::factory()->create();
        Membership::factory()->create([
            'company_id' => $company->id,
            'user_id' => $admin->id,
            'role' => Membership::ROLE_ADMIN,
        ]);

        $this->actingAs($admin)
            ->get('https://abate.clearedtowork.ca/')
            ->assertRedirect(route('companies.show', $company));
    }

    public function test_the_public_site_still_opens_on_the_main_domain(): void
    {
        $this->get('https://clearedtowork.ca/')
            ->assertOk();
    }
}

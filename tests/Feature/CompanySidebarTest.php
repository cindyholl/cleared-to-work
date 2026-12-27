<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CompanySidebarTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_admin_pages_share_the_company_menu_context(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();

        $this->actingAs($abateAdmin)
            ->get(route('companies.show', $abate))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('currentCompany.name', 'Abate and Associates')
                ->where('currentCompany.subdomain', 'abate')
                ->where('currentCompany.canManageTraining', true));

        $this->actingAs($abateAdmin)
            ->get(route('companies.lessons.index', $abate))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('currentCompany.subdomain', 'abate')
                ->where('currentCompany.canManageTraining', true));

        $this->actingAs($abateAdmin)
            ->get(route('companies.people.index', $abate))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/people')
                ->where('currentCompany.subdomain', 'abate'));

        $this->actingAs($abateAdmin)
            ->get(route('companies.branding.edit', $abate))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/branding')
                ->where('currentCompany.subdomain', 'abate'));
    }

    public function test_employee_company_pages_do_not_share_admin_menu_access(): void
    {
        [$abate] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();

        $this->actingAs($employee)
            ->get(route('companies.show', $abate))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('currentCompany.subdomain', 'abate')
                ->where('currentCompany.canManageTraining', false));

        $this->actingAs($employee)
            ->get(route('companies.people.index', $abate))
            ->assertNotFound();

        $this->actingAs($employee)
            ->get(route('companies.branding.edit', $abate))
            ->assertNotFound();
    }

    public function test_platform_pages_do_not_share_a_company_menu(): void
    {
        $owner = User::factory()->platformOwner()->create();

        $this->actingAs($owner)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('currentCompany', null));
    }

    /**
     * @return array{0: Company, 1: Company, 2: User}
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

        $abateAdmin = User::factory()->create([
            'name' => 'Abate Admin',
            'email' => 'abate-admin@example.com',
        ]);
        $abateEmployee = User::factory()->create([
            'name' => 'Abate Employee',
            'email' => 'abate-employee@example.com',
        ]);
        $harbourAdmin = User::factory()->create([
            'name' => 'Harbour Admin',
            'email' => 'harbour-admin@example.com',
        ]);
        $harbourEmployee = User::factory()->create([
            'name' => 'Harbour Employee',
            'email' => 'harbour-employee@example.com',
        ]);

        Membership::factory()->admin()->create([
            'company_id' => $abate->id,
            'user_id' => $abateAdmin->id,
        ]);
        Membership::factory()->create([
            'company_id' => $abate->id,
            'user_id' => $abateEmployee->id,
        ]);
        Membership::factory()->admin()->create([
            'company_id' => $harbour->id,
            'user_id' => $harbourAdmin->id,
        ]);
        Membership::factory()->create([
            'company_id' => $harbour->id,
            'user_id' => $harbourEmployee->id,
        ]);

        return [$abate, $harbour, $abateAdmin];
    }
}

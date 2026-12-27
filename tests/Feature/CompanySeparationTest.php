<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Membership;
use App\Models\User;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CompanySeparationTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_admin_can_see_only_their_own_company_people(): void
    {
        [$abate, $harbour, $abateAdmin, $harbourAdmin] = $this->twoCompanies();

        $this->actingAs($abateAdmin)
            ->get(route('companies.people.index', $abate))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/people')
                ->where('company.subdomain', 'abate')
                ->has('people', 2)
                ->where('people.0.email', 'abate-admin@example.com')
                ->where('people.1.email', 'abate-employee@example.com'));

        $this->actingAs($harbourAdmin)
            ->get(route('companies.people.index', $harbour))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/people')
                ->where('company.subdomain', 'harbour')
                ->has('people', 2)
                ->where('people.0.email', 'harbour-admin@example.com')
                ->where('people.1.email', 'harbour-employee@example.com'));
    }

    public function test_one_company_cannot_open_another_companys_pages(): void
    {
        [$abate, $harbour, $abateAdmin] = $this->twoCompanies();
        $harbourPerson = Membership::query()
            ->withoutGlobalScopes()
            ->where('company_id', $harbour->id)
            ->whereHas('user', fn ($query) => $query->where('email', 'harbour-employee@example.com'))
            ->firstOrFail();

        $this->actingAs($abateAdmin)
            ->get(route('companies.show', $harbour))
            ->assertNotFound();

        $this->actingAs($abateAdmin)
            ->get(route('companies.people.show', [$harbour, $harbourPerson]))
            ->assertNotFound();

        $this->actingAs($abateAdmin)
            ->get(route('companies.people.show', [$abate, $harbourPerson]))
            ->assertNotFound();

        $this->actingAs($abateAdmin)
            ->get(route('companies.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/index')
                ->has('companies', 1)
                ->where('companies.0.subdomain', 'abate')
                ->where('canCreate', false));
    }

    public function test_platform_owner_can_see_both_companies(): void
    {
        [$abate, $harbour] = $this->twoCompanies();
        $owner = User::factory()->platformOwner()->create();

        $this->actingAs($owner)
            ->get(route('companies.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/index')
                ->has('companies', 2)
                ->where('canCreate', true));

        $this->actingAs($owner)->get(route('companies.show', $abate))->assertOk();
        $this->actingAs($owner)->get(route('companies.show', $harbour))->assertOk();
        $this->actingAs($owner)->get(route('dashboard'))->assertOk();
    }

    public function test_company_user_cannot_open_the_visit_dashboard_or_create_a_company(): void
    {
        [, , $abateAdmin] = $this->twoCompanies();

        $this->actingAs($abateAdmin)
            ->get(route('dashboard'))
            ->assertRedirect(route('companies.show', 'abate', absolute: false));

        $this->actingAs($abateAdmin)
            ->post(route('companies.store'), [
                'name' => 'Should Not Exist',
                'subdomain' => 'blocked',
                'contact_email' => 'blocked@example.com',
            ])
            ->assertNotFound();

        $this->assertDatabaseMissing('companies', ['subdomain' => 'blocked']);
    }

    public function test_inactive_membership_cannot_open_the_company(): void
    {
        [$abate] = $this->twoCompanies();
        $inactive = User::factory()->create(['email' => 'inactive@example.com']);
        Membership::factory()->inactive()->create([
            'company_id' => $abate->id,
            'user_id' => $inactive->id,
        ]);

        $this->actingAs($inactive)
            ->get(route('companies.show', $abate))
            ->assertNotFound();
    }

    public function test_person_in_two_companies_can_open_both_and_not_a_third(): void
    {
        [$abate, $harbour] = $this->twoCompanies();
        $third = Company::factory()->create(['subdomain' => 'third']);
        $dual = User::factory()->create(['email' => 'dual@example.com']);

        Membership::factory()->create([
            'company_id' => $abate->id,
            'user_id' => $dual->id,
        ]);
        Membership::factory()->create([
            'company_id' => $harbour->id,
            'user_id' => $dual->id,
        ]);

        $this->actingAs($dual)->get(route('companies.show', $abate))->assertOk();
        $this->actingAs($dual)->get(route('companies.show', $harbour))->assertOk();
        $this->actingAs($dual)->get(route('companies.show', $third))->assertNotFound();
    }

    public function test_company_scope_hides_other_company_memberships(): void
    {
        [$abate, $harbour] = $this->twoCompanies();

        app(CurrentCompany::class)->set($abate);

        $emails = Membership::query()
            ->with('user')
            ->get()
            ->pluck('user.email')
            ->all();

        $this->assertEqualsCanonicalizing(
            ['abate-admin@example.com', 'abate-employee@example.com'],
            $emails,
        );
        $this->assertFalse(
            Membership::query()
                ->where('company_id', $harbour->id)
                ->exists(),
        );
    }

    public function test_platform_owner_can_create_a_company(): void
    {
        $owner = User::factory()->platformOwner()->create();

        $this->actingAs($owner)
            ->post(route('companies.store'), [
                'name' => 'Northline Test',
                'subdomain' => 'northline',
                'contact_email' => 'northline@example.com',
            ])
            ->assertRedirect(route('companies.show', 'northline', absolute: false));

        $this->assertDatabaseHas('companies', [
            'name' => 'Northline Test',
            'subdomain' => 'northline',
        ]);
    }

    public function test_employee_cannot_see_coworker_emails_or_mobiles(): void
    {
        [$abate] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        $coworker = User::query()->where('email', 'abate-admin@example.com')->firstOrFail();

        $employeeMembership = Membership::query()
            ->withoutGlobalScopes()
            ->where('company_id', $abate->id)
            ->where('user_id', $employee->id)
            ->firstOrFail();
        $coworkerMembership = Membership::query()
            ->withoutGlobalScopes()
            ->where('company_id', $abate->id)
            ->where('user_id', $coworker->id)
            ->firstOrFail();

        $employeeMembership->forceFill(['mobile' => '4165550100'])->save();
        $coworkerMembership->forceFill(['mobile' => '4165550199'])->save();

        $this->actingAs($employee)
            ->get(route('companies.show', $abate))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/show')
                ->missing('people'));

        $this->actingAs($employee)
            ->get(route('companies.people.index', $abate))
            ->assertNotFound();

        $this->actingAs($employee)
            ->get(route('companies.people.show', [$abate, $coworkerMembership]))
            ->assertNotFound();

        $this->actingAs($employee)
            ->get(route('companies.people.show', [$abate, $employeeMembership]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/person')
                ->where('person.email', 'abate-employee@example.com')
                ->where('person.mobile', '4165550100'));
    }

    public function test_company_admin_can_still_see_person_email_and_mobile(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        $employeeMembership = Membership::query()
            ->withoutGlobalScopes()
            ->where('company_id', $abate->id)
            ->where('user_id', $employee->id)
            ->firstOrFail();
        $employeeMembership->forceFill(['mobile' => '4165550100'])->save();

        $this->actingAs($abateAdmin)
            ->get(route('companies.people.show', [$abate, $employeeMembership]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/person')
                ->where('person.email', 'abate-employee@example.com')
                ->where('person.mobile', '4165550100'));
    }

    public function test_reserved_subdomain_is_rejected(): void
    {
        $owner = User::factory()->platformOwner()->create();

        $this->actingAs($owner)
            ->from(route('companies.index'))
            ->post(route('companies.store'), [
                'name' => 'Admin Co',
                'subdomain' => 'admin',
            ])
            ->assertRedirect(route('companies.index'))
            ->assertSessionHasErrors('subdomain');
    }

    /**
     * @return array{0: Company, 1: Company, 2: User, 3: User}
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

        return [$abate, $harbour, $abateAdmin, $harbourAdmin];
    }
}

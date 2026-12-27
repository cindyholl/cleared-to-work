<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class EmailCorrectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_owner_can_correct_an_email_and_the_log_keeps_the_change(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();
        $owner = User::factory()->platformOwner()->create([
            'name' => 'Platform Owner',
            'email' => 'owner@example.com',
        ]);
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        $membership = $this->membership($abate, $employee);

        $this->actingAs($owner)
            ->from(route('companies.people.show', [$abate, $membership]))
            ->post(route('companies.people.email.update', [$abate, $membership]), [
                'email' => 'Casey.Corrected@Example.com',
            ])
            ->assertRedirect(route('companies.people.show', [$abate, $membership]));

        $this->assertSame('casey.corrected@example.com', $employee->fresh()->email);

        $log = AuditLog::query()->withoutGlobalScopes()->first();

        $this->assertNotNull($log);
        $this->assertSame($abate->id, $log->company_id);
        $this->assertSame($employee->id, $log->user_id);
        $this->assertSame($owner->id, $log->changed_by);
        $this->assertSame(AuditLog::ACTION_EMAIL_CORRECTED, $log->action);
        $this->assertSame('abate-employee@example.com', $log->old_email);
        $this->assertSame('casey.corrected@example.com', $log->new_email);
        $this->assertNotNull($log->created_at);

        $this->actingAs($abateAdmin)
            ->get(route('companies.email-log.index', $abate))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/email-log')
                ->has('corrections', 1)
                ->where('corrections.0.old_email', 'abate-employee@example.com')
                ->where('corrections.0.new_email', 'casey.corrected@example.com')
                ->where('corrections.0.changed_by', 'Platform Owner'));

        $this->post(route('logout'));

        $this->post(route('login.store'), [
            'email' => 'casey.corrected@example.com',
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($employee->fresh());
    }

    public function test_a_company_admin_cannot_change_an_employee_email(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        $membership = $this->membership($abate, $employee);

        $this->actingAs($abateAdmin)
            ->get(route('companies.people.show', [$abate, $membership]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/person')
                ->where('canCorrectEmail', false));

        $this->actingAs($abateAdmin)
            ->post(route('companies.people.email.update', [$abate, $membership]), [
                'email' => 'admin-changed@example.com',
            ])
            ->assertForbidden();

        $this->assertSame('abate-employee@example.com', $employee->fresh()->email);
        $this->assertSame(0, AuditLog::query()->withoutGlobalScopes()->count());
    }

    public function test_an_employee_cannot_correct_an_email(): void
    {
        [$abate] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        $membership = $this->membership($abate, $employee);

        $this->actingAs($employee)
            ->post(route('companies.people.email.update', [$abate, $membership]), [
                'email' => 'self-changed@example.com',
            ])
            ->assertForbidden();

        $this->actingAs($employee)
            ->get(route('companies.email-log.index', $abate))
            ->assertNotFound();

        $this->assertSame('abate-employee@example.com', $employee->fresh()->email);
    }

    public function test_one_company_cannot_see_another_companys_email_log(): void
    {
        [$abate, $harbour, $abateAdmin] = $this->twoCompanies();
        $owner = User::factory()->platformOwner()->create();
        $harbourAdmin = User::query()->where('email', 'harbour-admin@example.com')->firstOrFail();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        $membership = $this->membership($abate, $employee);

        $this->actingAs($owner)
            ->post(route('companies.people.email.update', [$abate, $membership]), [
                'email' => 'abate-only@example.com',
            ])
            ->assertRedirect();

        $this->actingAs($harbourAdmin)
            ->get(route('companies.email-log.index', $harbour))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/email-log')
                ->has('corrections', 0)
                ->missing('corrections.0'));

        $this->actingAs($harbourAdmin)
            ->get(route('companies.email-log.index', $abate))
            ->assertNotFound();

        $this->actingAs($abateAdmin)
            ->get(route('companies.email-log.index', $harbour))
            ->assertNotFound();

        $harbourPerson = $this->membership(
            $harbour,
            User::query()->where('email', 'harbour-employee@example.com')->firstOrFail(),
        );

        $this->actingAs($harbourAdmin)
            ->post(route('companies.people.email.update', [$abate, $membership]), [
                'email' => 'stolen@example.com',
            ])
            ->assertNotFound();

        $this->actingAs($owner)
            ->post(route('companies.people.email.update', [$abate, $harbourPerson]), [
                'email' => 'wrong-company@example.com',
            ])
            ->assertNotFound();

        $this->assertSame('abate-only@example.com', $employee->fresh()->email);
        $this->assertTrue(User::query()->where('email', 'harbour-employee@example.com')->exists());
    }

    public function test_correcting_a_dual_company_email_logs_it_for_each_company_that_holds_the_person(): void
    {
        [$abate, $harbour] = $this->twoCompanies();
        $owner = User::factory()->platformOwner()->create([
            'name' => 'Platform Owner',
        ]);
        $dual = User::factory()->create([
            'name' => 'Dual Member',
            'email' => 'dual@example.com',
        ]);
        Membership::factory()->create([
            'company_id' => $abate->id,
            'user_id' => $dual->id,
        ]);
        Membership::factory()->create([
            'company_id' => $harbour->id,
            'user_id' => $dual->id,
        ]);
        $abateMembership = $this->membership($abate, $dual);

        $this->actingAs($owner)
            ->post(route('companies.people.email.update', [$abate, $abateMembership]), [
                'email' => 'dual.corrected@example.com',
            ])
            ->assertRedirect();

        $this->assertSame('dual.corrected@example.com', $dual->fresh()->email);
        $this->assertSame(2, AuditLog::query()->withoutGlobalScopes()->count());

        $this->actingAs($owner)
            ->get(route('companies.email-log.index', $abate))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('corrections', 1)
                ->where('corrections.0.new_email', 'dual.corrected@example.com'));

        $this->actingAs($owner)
            ->get(route('companies.email-log.index', $harbour))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('corrections', 1)
                ->where('corrections.0.new_email', 'dual.corrected@example.com'));
    }

    public function test_a_corrected_email_must_be_unique(): void
    {
        [$abate] = $this->twoCompanies();
        $owner = User::factory()->platformOwner()->create();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        $membership = $this->membership($abate, $employee);

        $this->actingAs($owner)
            ->from(route('companies.people.show', [$abate, $membership]))
            ->post(route('companies.people.email.update', [$abate, $membership]), [
                'email' => 'abate-admin@example.com',
            ])
            ->assertRedirect(route('companies.people.show', [$abate, $membership]))
            ->assertSessionHasErrors('email');

        $this->assertSame('abate-employee@example.com', $employee->fresh()->email);
        $this->assertSame(0, AuditLog::query()->withoutGlobalScopes()->count());
    }

    private function membership(Company $company, User $user): Membership
    {
        return Membership::query()
            ->withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('user_id', $user->id)
            ->firstOrFail();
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

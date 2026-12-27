<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Lesson;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CompanyContactTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_admin_can_save_who_to_call(): void
    {
        [$company, $admin] = $this->companyAdmin();

        $this->actingAs($admin)
            ->from(route('companies.branding.edit', $company))
            ->post(route('companies.contact.update', $company), [
                'contact_role' => 'lead_hand',
                'contact_name' => 'Morgan Ellis',
                'contact_phone' => '555-0148',
            ])
            ->assertRedirect(route('companies.branding.edit', $company));

        $company->refresh();

        $this->assertSame('lead_hand', $company->contact_role);
        $this->assertSame('Morgan Ellis', $company->contact_name);
        $this->assertSame('555-0148', $company->contact_phone);

        $this->actingAs($admin)
            ->get(route('companies.branding.edit', $company))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/branding')
                ->where('company.contact_role', 'lead_hand')
                ->where('company.contact_name', 'Morgan Ellis')
                ->where('company.contact_phone', '555-0148'));
    }

    public function test_lesson_html_shows_the_company_contact(): void
    {
        [$company, $admin] = $this->companyAdmin();
        $company->forceFill([
            'contact_role' => 'supervisor',
            'contact_name' => 'Morgan Ellis',
            'contact_phone' => '555-0148',
        ])->save();

        $lesson = Lesson::factory()->create([
            'company_id' => $company->id,
            'type' => Lesson::TYPE_TEXT,
            'body' => '<h3>[[contact_role]]</h3><p>Name: [[contact_name]]</p><p>Number: [[contact_phone]]</p>',
        ]);

        $this->actingAs($admin)
            ->get(route('companies.lessons.show', [$company, $lesson]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('lesson.body_html', '<h3>Supervisor</h3><p>Name: Morgan Ellis</p><p>Number: 555-0148</p>'));
    }

    public function test_company_admin_can_save_workplace_locations(): void
    {
        [$company, $admin] = $this->companyAdmin();

        $this->actingAs($admin)
            ->from(route('companies.branding.edit', $company))
            ->post(route('companies.workplace.update', $company), [
                'sds_location' => 'Binder in the lunch room',
                'eyewash_location' => 'Beside the loading dock',
            ])
            ->assertRedirect(route('companies.branding.edit', $company));

        $company->refresh();

        $this->assertSame('Binder in the lunch room', $company->sds_location);
        $this->assertSame('Beside the loading dock', $company->eyewash_location);

        $this->actingAs($admin)
            ->get(route('companies.branding.edit', $company))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/branding')
                ->where('company.sds_location', 'Binder in the lunch room')
                ->where('company.eyewash_location', 'Beside the loading dock'));
    }

    public function test_lesson_html_shows_the_workplace_locations(): void
    {
        [$company, $admin] = $this->companyAdmin();
        $company->forceFill([
            'sds_location' => 'Binder in the lunch room',
            'eyewash_location' => 'Beside the loading dock',
        ])->save();

        $lesson = Lesson::factory()->create([
            'company_id' => $company->id,
            'type' => Lesson::TYPE_TEXT,
            'body' => '<p>Sheets: [[sds_location]]</p><p>Eyewash: [[eyewash_location]]</p>',
        ]);

        $this->actingAs($admin)
            ->get(route('companies.lessons.show', [$company, $lesson]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('lesson.body_html', '<p>Sheets: Binder in the lunch room</p><p>Eyewash: Beside the loading dock</p>'));
    }

    public function test_an_employee_cannot_change_workplace_locations(): void
    {
        [$company] = $this->companyAdmin();
        $employee = User::factory()->create();
        Membership::factory()->create([
            'company_id' => $company->id,
            'user_id' => $employee->id,
        ]);

        $this->actingAs($employee)
            ->post(route('companies.workplace.update', $company), [
                'sds_location' => 'Binder in the lunch room',
                'eyewash_location' => 'Beside the loading dock',
            ])
            ->assertForbidden();
    }

    public function test_policy_html_shows_the_company_details(): void
    {
        [$company, $admin] = $this->companyAdmin();
        $company->forceFill([
            'contact_role' => 'supervisor',
            'contact_name' => 'Morgan Ellis',
            'contact_phone' => '555-0148',
            'owner_name' => 'Riley Chen',
            'safety_rep' => 'Jordan Hale',
            'first_aid' => 'Sam Ortiz',
            'policy_date' => '2026-03-04',
        ])->save();

        $lesson = Lesson::factory()->create([
            'company_id' => $company->id,
            'type' => Lesson::TYPE_POLICY,
            'body' => '<p>Company: [[company_name]]</p><p>[[contact_role]]: [[contact_name]]</p><p>Number: [[contact_phone]]</p><p>Owner: [[owner_name]]</p><p>Rep: [[safety_rep]]</p><p>First aid: [[first_aid]]</p><p>Date: [[policy_date]]</p>',
        ]);

        $this->actingAs($admin)
            ->get(route('companies.lessons.show', [$company, $lesson]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('lesson.body_html', '<p>Company: Abate and Associates</p><p>Supervisor: Morgan Ellis</p><p>Number: 555-0148</p><p>Owner: Riley Chen</p><p>Rep: Jordan Hale</p><p>First aid: Sam Ortiz</p><p>Date: 4 March 2026</p>'));
    }

    public function test_company_admin_can_save_policy_details(): void
    {
        [$company, $admin] = $this->companyAdmin();

        $this->actingAs($admin)
            ->from(route('companies.branding.edit', $company))
            ->post(route('companies.policy-details.update', $company), [
                'owner_name' => 'Riley Chen',
                'safety_rep' => 'Jordan Hale',
                'first_aid' => 'Sam Ortiz',
                'policy_date' => '2026-03-04',
            ])
            ->assertRedirect(route('companies.branding.edit', $company));

        $lesson = Lesson::factory()->create([
            'company_id' => $company->id,
            'type' => Lesson::TYPE_POLICY,
            'body' => '<p>Approved by: [[owner_name]]</p>',
        ]);

        $this->actingAs($admin)
            ->from(route('companies.lessons.show', [$company, $lesson]))
            ->post(route('companies.policy-details.update', $company), [
                'owner_name' => 'Riley Chen',
                'safety_rep' => 'Jordan Hale',
                'first_aid' => 'Sam Ortiz',
                'policy_date' => '2026-03-04',
            ])
            ->assertRedirect(route('companies.lessons.show', [$company, $lesson]));

        $this->actingAs($admin)
            ->get(route('companies.lessons.show', [$company, $lesson]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('policyDetails.owner_name', 'Riley Chen')
                ->where('lesson.body_html', '<p>Approved by: Riley Chen</p>'));

        $company->refresh();

        $this->assertSame('Riley Chen', $company->owner_name);
        $this->assertSame('Jordan Hale', $company->safety_rep);
        $this->assertSame('Sam Ortiz', $company->first_aid);
        $this->assertSame('2026-03-04', $company->policy_date?->toDateString());

        $this->actingAs($admin)
            ->get(route('companies.branding.edit', $company))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/branding')
                ->where('company.owner_name', 'Riley Chen')
                ->where('company.safety_rep', 'Jordan Hale')
                ->where('company.first_aid', 'Sam Ortiz')
                ->where('company.policy_date', '2026-03-04'));
    }

    public function test_an_employee_cannot_change_policy_details(): void
    {
        [$company] = $this->companyAdmin();
        $employee = User::factory()->create();
        Membership::factory()->create([
            'company_id' => $company->id,
            'user_id' => $employee->id,
        ]);

        $this->actingAs($employee)
            ->post(route('companies.policy-details.update', $company), [
                'owner_name' => 'Riley Chen',
                'safety_rep' => 'Jordan Hale',
                'first_aid' => 'Sam Ortiz',
                'policy_date' => '2026-03-04',
            ])
            ->assertForbidden();
    }

    public function test_an_employee_cannot_change_who_to_call(): void
    {
        [$company] = $this->companyAdmin();
        $employee = User::factory()->create();
        Membership::factory()->create([
            'company_id' => $company->id,
            'user_id' => $employee->id,
        ]);

        $this->actingAs($employee)
            ->post(route('companies.contact.update', $company), [
                'contact_role' => 'supervisor',
                'contact_name' => 'Morgan Ellis',
                'contact_phone' => '555-0148',
            ])
            ->assertForbidden();
    }

    /**
     * @return array{0: Company, 1: User}
     */
    private function companyAdmin(): array
    {
        $company = Company::factory()->create([
            'name' => 'Abate and Associates',
            'subdomain' => 'abate',
        ]);
        $admin = User::factory()->create();
        Membership::factory()->admin()->create([
            'company_id' => $company->id,
            'user_id' => $admin->id,
        ]);

        return [$company, $admin];
    }
}

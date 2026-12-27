<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\LearningPath;
use App\Models\LearningPathLesson;
use App\Models\Lesson;
use App\Models\Membership;
use App\Models\Payment;
use App\Models\User;
use App\Support\BillingEvents;
use App\Support\CompanyBilling;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BillingTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_invite_needs_no_seat_and_employee_invite_needs_a_free_paid_seat(): void
    {
        [$abate, , $abateAdmin, $owner] = $this->twoCompanies();
        $abate->forceFill([
            'billing_status' => Company::BILLING_CURRENT,
            'paid_seats' => 0,
        ])->save();

        $this->actingAs($owner)
            ->post(route('companies.invitations.store', $abate), [
                'name' => 'Second Admin',
                'email' => 'second-admin@example.com',
                'role' => Membership::ROLE_ADMIN,
            ])
            ->assertRedirect();

        $this->actingAs($abateAdmin)
            ->from(route('companies.people.index', $abate))
            ->post(route('companies.invitations.store', $abate), [
                'name' => 'New Hire',
                'email' => 'new-hire@example.com',
                'role' => Membership::ROLE_EMPLOYEE,
            ])
            ->assertRedirect(route('companies.people.index', $abate))
            ->assertSessionHasErrors('role');

        $abate->forceFill(['paid_seats' => 1])->save();

        $this->actingAs($abateAdmin)
            ->post(route('companies.invitations.store', $abate), [
                'name' => 'New Hire',
                'email' => 'new-hire@example.com',
                'role' => Membership::ROLE_EMPLOYEE,
            ])
            ->assertRedirect();

        $this->assertSame(0, CompanyBilling::seats($abate->fresh())['free']);
    }

    public function test_deactivated_employee_still_holds_the_paid_seat(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        $membership = Membership::query()->withoutGlobalScopes()
            ->where('company_id', $abate->id)
            ->where('user_id', $employee->id)
            ->firstOrFail();

        $abate->forceFill(['paid_seats' => 1])->save();

        $this->actingAs($abateAdmin)
            ->post(route('companies.people.deactivate', [$abate, $membership]))
            ->assertRedirect();

        $seats = CompanyBilling::seats($abate->fresh());
        $this->assertSame(1, $seats['used']);
        $this->assertSame(0, $seats['free']);

        $this->actingAs($abateAdmin)
            ->from(route('companies.people.index', $abate))
            ->post(route('companies.invitations.store', $abate), [
                'name' => 'Replacement',
                'email' => 'replacement@example.com',
                'role' => Membership::ROLE_EMPLOYEE,
            ])
            ->assertSessionHasErrors('role');
    }

    public function test_unpaid_company_cannot_invite_or_assign_new_training_but_records_stay_readable(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();
        $path = $this->pathWithLesson($abate);

        $abate->forceFill([
            'billing_status' => Company::BILLING_NOT_STARTED,
            'paid_seats' => 5,
        ])->save();

        $this->actingAs($abateAdmin)
            ->from(route('companies.people.index', $abate))
            ->post(route('companies.invitations.store', $abate), [
                'name' => 'New Hire',
                'email' => 'new-hire@example.com',
                'role' => Membership::ROLE_EMPLOYEE,
            ])
            ->assertSessionHasErrors('role');

        $this->actingAs($abateAdmin)
            ->from(route('companies.paths.show', [$abate, $path]))
            ->post(route('companies.paths.assignments.store', [$abate, $path]), [
                'user_id' => $employee->id,
            ])
            ->assertSessionHasErrors('user_id');

        $this->actingAs($abateAdmin)
            ->get(route('companies.records.index', $abate))
            ->assertOk();

        $this->actingAs($abateAdmin)
            ->get(route('companies.subscription.show', $abate))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/subscription')
                ->where('billing.billing_status', 'not_started'));
    }

    public function test_founding_prices_apply_only_when_the_platform_owner_sets_them(): void
    {
        [$abate, $harbour, $abateAdmin, $owner] = $this->twoCompanies();

        $this->assertSame('$795', CompanyBilling::money(CompanyBilling::yearlyCents($abate)));
        $this->assertSame('$25', CompanyBilling::money(CompanyBilling::seatCents($abate)));

        $this->actingAs($abateAdmin)
            ->post(route('companies.billing.plan', $abate), [
                'plan' => Company::PLAN_FOUNDING,
            ])
            ->assertNotFound();

        $this->actingAs($owner)
            ->post(route('companies.billing.plan', $abate), [
                'plan' => Company::PLAN_FOUNDING,
            ])
            ->assertRedirect();

        $abate->refresh();
        $this->assertSame(Company::PLAN_FOUNDING, $abate->plan);
        $this->assertSame('$495', CompanyBilling::money(CompanyBilling::yearlyCents($abate)));
        $this->assertSame('$20', CompanyBilling::money(CompanyBilling::seatCents($abate)));
        $this->assertSame(Company::PLAN_STANDARD, $harbour->fresh()->plan);
    }

    public function test_one_company_cannot_see_another_companys_billing(): void
    {
        [$abate, $harbour, , , $harbourAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();

        $this->actingAs($harbourAdmin)
            ->get(route('companies.subscription.show', $abate))
            ->assertNotFound();

        $this->actingAs($employee)
            ->get(route('companies.subscription.show', $abate))
            ->assertNotFound();

        $this->actingAs($harbourAdmin)
            ->get(route('companies.subscription.show', $harbour))
            ->assertOk();
    }

    public function test_unused_seats_can_be_removed_and_seats_in_use_cannot(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();

        foreach (['seat-two@example.com', 'seat-three@example.com', 'seat-four@example.com'] as $email) {
            $user = User::factory()->create(['email' => $email]);
            Membership::factory()->create([
                'company_id' => $abate->id,
                'user_id' => $user->id,
            ]);
        }

        $abate->forceFill([
            'billing_status' => Company::BILLING_CURRENT,
            'paid_seats' => 4,
        ])->save();

        $this->actingAs($abateAdmin)
            ->get(route('companies.subscription.show', $abate))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('billing.seats_paid', 4)
                ->where('billing.seats_used', 4)
                ->where('billing.seats_minimum', 4));

        $this->actingAs($abateAdmin)
            ->from(route('companies.subscription.show', $abate))
            ->post(route('companies.subscription.seats.reduce', $abate), [
                'seats' => 3,
            ])
            ->assertRedirect(route('companies.subscription.show', $abate))
            ->assertSessionHasErrors('seats');

        $this->assertSame(4, $abate->fresh()->paid_seats);

        $abate->forceFill(['paid_seats' => 5])->save();

        $this->actingAs($abateAdmin)
            ->post(route('companies.subscription.seats.reduce', $abate), [
                'seats' => 4,
            ])
            ->assertRedirect(route('companies.subscription.show', $abate));

        $this->assertSame(4, $abate->fresh()->paid_seats);

        $this->actingAs($employee)
            ->post(route('companies.subscription.seats.reduce', $abate), [
                'seats' => 4,
            ])
            ->assertForbidden();
    }

    public function test_a_pending_employee_invitation_keeps_its_seat(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();
        $abate->forceFill([
            'billing_status' => Company::BILLING_CURRENT,
            'paid_seats' => 2,
        ])->save();

        $this->actingAs($abateAdmin)
            ->post(route('companies.invitations.store', $abate), [
                'name' => 'Held Seat',
                'email' => 'held-seat@example.com',
                'role' => Membership::ROLE_EMPLOYEE,
            ])
            ->assertRedirect();

        $this->actingAs($abateAdmin)
            ->from(route('companies.subscription.show', $abate))
            ->post(route('companies.subscription.seats.reduce', $abate), [
                'seats' => 1,
            ])
            ->assertRedirect(route('companies.subscription.show', $abate))
            ->assertSessionHasErrors('seats');

        $this->assertSame(2, $abate->fresh()->paid_seats);
        $this->assertSame(2, CompanyBilling::seats($abate->fresh())['minimum']);
    }

    public function test_local_checkout_records_yearly_fee_and_seats_without_stripe_keys(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();
        $abate->forceFill([
            'billing_status' => Company::BILLING_NOT_STARTED,
            'paid_seats' => 0,
            'renewal_date' => null,
        ])->save();

        $this->actingAs($abateAdmin)
            ->post(route('companies.subscription.yearly', $abate))
            ->assertRedirect(route('companies.subscription.show', $abate));

        $abate->refresh();
        $this->assertSame(Company::BILLING_CURRENT, $abate->billing_status);
        $this->assertNotNull($abate->renewal_date);

        $this->actingAs($abateAdmin)
            ->post(route('companies.subscription.seats', $abate), [
                'quantity' => 2,
            ])
            ->assertRedirect(route('companies.subscription.show', $abate));

        $this->assertSame(2, $abate->fresh()->paid_seats);
        $this->assertSame(2, Payment::query()->withoutGlobalScopes()->where('status', Payment::STATUS_PAID)->count());
    }

    public function test_checkout_webhook_marks_the_company_paid_and_adds_seats(): void
    {
        [$abate] = $this->twoCompanies();
        $abate->forceFill([
            'billing_status' => Company::BILLING_NOT_STARTED,
            'paid_seats' => 0,
        ])->save();

        $yearly = Payment::query()->withoutGlobalScopes()->create([
            'company_id' => $abate->id,
            'kind' => Payment::KIND_YEARLY,
            'status' => Payment::STATUS_PENDING,
            'amount_cents' => 79500,
            'currency' => 'cad',
            'quantity' => 1,
        ]);

        BillingEvents::checkoutCompleted([
            'id' => 'cs_test_yearly',
            'payment_status' => 'paid',
            'status' => 'complete',
            'customer' => 'cus_test',
            'subscription' => 'sub_test',
            'client_reference_id' => (string) $abate->id,
            'metadata' => [
                'company_id' => (string) $abate->id,
                'payment_id' => (string) $yearly->id,
                'kind' => Payment::KIND_YEARLY,
            ],
        ]);

        $abate->refresh();
        $this->assertSame(Company::BILLING_CURRENT, $abate->billing_status);
        $this->assertSame('cus_test', $abate->stripe_customer_id);
        $this->assertSame('sub_test', $abate->stripe_subscription_id);

        $seats = Payment::query()->withoutGlobalScopes()->create([
            'company_id' => $abate->id,
            'kind' => Payment::KIND_SEATS,
            'status' => Payment::STATUS_PENDING,
            'amount_cents' => 5000,
            'currency' => 'cad',
            'quantity' => 2,
        ]);

        BillingEvents::checkoutCompleted([
            'id' => 'cs_test_seats',
            'payment_status' => 'paid',
            'status' => 'complete',
            'metadata' => [
                'company_id' => (string) $abate->id,
                'payment_id' => (string) $seats->id,
                'kind' => Payment::KIND_SEATS,
            ],
        ]);

        $this->assertSame(2, $abate->fresh()->paid_seats);
    }

    public function test_platform_owner_can_grant_complimentary_seats(): void
    {
        [$abate, , $abateAdmin, $owner] = $this->twoCompanies();
        $abate->forceFill(['paid_seats' => 0])->save();

        $this->actingAs($abateAdmin)
            ->post(route('companies.billing.seats', $abate), [
                'quantity' => 3,
                'reason' => 'Pilot seats',
            ])
            ->assertNotFound();

        $this->actingAs($owner)
            ->post(route('companies.billing.seats', $abate), [
                'quantity' => 3,
                'reason' => 'Pilot seats',
            ])
            ->assertRedirect();

        $this->assertSame(3, $abate->fresh()->paid_seats);
    }

    private function pathWithLesson(Company $company): LearningPath
    {
        $lesson = Lesson::factory()->create([
            'company_id' => $company->id,
            'title' => 'Site rules',
        ]);
        $path = LearningPath::factory()->create([
            'company_id' => $company->id,
            'title' => 'New worker path',
        ]);
        LearningPathLesson::factory()->create([
            'company_id' => $company->id,
            'learning_path_id' => $path->id,
            'lesson_id' => $lesson->id,
            'position' => 1,
        ]);

        return $path;
    }

    /**
     * @return array{0: Company, 1: Company, 2: User, 3: User, 4: User}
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

        $owner = User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);
        $owner->forceFill(['is_platform_owner' => true])->save();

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

        return [$abate, $harbour, $abateAdmin, $owner, $harbourAdmin];
    }
}

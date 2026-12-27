<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Membership;
use App\Models\User;
use App\Support\BrandColour;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CompanyBrandingTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_admin_can_set_logo_and_colour(): void
    {
        Storage::fake('local');

        [$abate, , $abateAdmin] = $this->twoCompanies();

        $this->actingAs($abateAdmin)
            ->from(route('companies.branding.edit', $abate))
            ->post(route('companies.branding.update', $abate), [
                'colour' => '#0B6E4F',
                'logo' => UploadedFile::fake()->image('abate-test-logo.png', 80, 80),
            ])
            ->assertRedirect(route('companies.branding.edit', $abate))
            ->assertSessionMissing('brandingWarning');

        $abate->refresh();

        $this->assertSame('#0b6e4f', $abate->colour);
        $this->assertNotNull($abate->logo);
        Storage::disk('local')->assertExists($abate->logo);

        $this->actingAs($abateAdmin)
            ->get(route('companies.branding.edit', $abate))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('companies/branding')
                ->where('branding.colour', '#0b6e4f')
                ->where('branding.logoUrl', route('companies.logo', $abate))
                ->where('company.colour', '#0b6e4f'));

        $this->actingAs($abateAdmin)
            ->get(route('companies.logo', $abate))
            ->assertOk();
    }

    public function test_a_pale_colour_is_darkened_and_the_person_is_warned(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();

        $this->assertTrue(BrandColour::isPaleOnWhite('#f4efe6'));

        $this->actingAs($abateAdmin)
            ->from(route('companies.branding.edit', $abate))
            ->post(route('companies.branding.update', $abate), [
                'colour' => '#f4efe6',
            ])
            ->assertRedirect(route('companies.branding.edit', $abate))
            ->assertSessionHas(
                'brandingWarning',
                'That colour is too pale to see on white. A darker shade was saved.',
            );

        $saved = $abate->fresh()->colour;

        $this->assertNotSame('#f4efe6', $saved);
        $this->assertFalse(BrandColour::isPaleOnWhite($saved));
    }

    public function test_an_employee_cannot_change_branding(): void
    {
        [$abate] = $this->twoCompanies();
        $employee = User::query()->where('email', 'abate-employee@example.com')->firstOrFail();

        $this->actingAs($employee)
            ->post(route('companies.branding.update', $abate), [
                'colour' => '#0b6e4f',
            ])
            ->assertForbidden();

        $this->assertNull($abate->fresh()->colour);
    }

    public function test_one_company_cannot_change_another_companys_branding(): void
    {
        Storage::fake('local');

        [$abate, $harbour, $abateAdmin] = $this->twoCompanies();
        $harbourAdmin = User::query()->where('email', 'harbour-admin@example.com')->firstOrFail();

        $this->actingAs($abateAdmin)
            ->post(route('companies.branding.update', $abate), [
                'colour' => '#0b6e4f',
                'logo' => UploadedFile::fake()->image('abate-test-logo.png', 80, 80),
            ])
            ->assertRedirect();

        $this->actingAs($harbourAdmin)
            ->post(route('companies.branding.update', $harbour), [
                'colour' => '#1d4e89',
            ])
            ->assertRedirect();

        $this->actingAs($harbourAdmin)
            ->post(route('companies.branding.update', $abate), [
                'colour' => '#9b1d20',
            ])
            ->assertNotFound();

        $this->actingAs($harbourAdmin)
            ->get(route('companies.logo', $abate))
            ->assertNotFound();

        $this->actingAs($abateAdmin)
            ->get(route('companies.show', $harbour))
            ->assertNotFound();

        $this->assertSame('#0b6e4f', $abate->fresh()->colour);
        $this->assertSame('#1d4e89', $harbour->fresh()->colour);

        $this->actingAs($abateAdmin)
            ->get(route('companies.show', $abate))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('branding.colour', '#0b6e4f'));

        $this->actingAs($harbourAdmin)
            ->get(route('companies.show', $harbour))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('branding.colour', '#1d4e89'));
    }

    public function test_login_page_does_not_receive_company_branding(): void
    {
        [$abate, , $abateAdmin] = $this->twoCompanies();

        $this->actingAs($abateAdmin)
            ->post(route('companies.branding.update', $abate), [
                'colour' => '#0b6e4f',
            ])
            ->assertRedirect();

        $this->post(route('logout'));

        $this->get(route('login'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/login')
                ->where('branding', null));

        $this->get(route('home'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('welcome')
                ->where('branding', null));
    }

    public function test_platform_owner_can_set_branding_for_a_company(): void
    {
        [$abate] = $this->twoCompanies();
        $owner = User::factory()->platformOwner()->create();

        $this->actingAs($owner)
            ->post(route('companies.branding.update', $abate), [
                'colour' => '#0b6e4f',
            ])
            ->assertRedirect();

        $this->assertSame('#0b6e4f', $abate->fresh()->colour);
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

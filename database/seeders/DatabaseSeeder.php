<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $owner = User::query()->firstOrCreate(
            ['email' => 'test@example.com'],
            [
                'name' => 'Test User',
                'password' => 'password',
                'email_verified_at' => now(),
            ],
        );
        $owner->forceFill(['is_platform_owner' => true])->save();

        $abate = Company::query()->firstOrCreate(
            ['subdomain' => 'abate'],
            [
                'name' => 'Abate and Associates',
                'contact_email' => 'abate-admin@example.com',
                'status' => 'active',
            ],
        );

        $harbour = Company::query()->firstOrCreate(
            ['subdomain' => 'harbour'],
            [
                'name' => 'Harbour Test Company',
                'contact_email' => 'harbour-admin@example.com',
                'status' => 'active',
            ],
        );

        $this->member('Abate Admin', 'abate-admin@example.com', $abate, Membership::ROLE_ADMIN);
        $this->member('Abate Employee', 'abate-employee@example.com', $abate, Membership::ROLE_EMPLOYEE);
        $this->member('Harbour Admin', 'harbour-admin@example.com', $harbour, Membership::ROLE_ADMIN);
        $this->member('Harbour Employee', 'harbour-employee@example.com', $harbour, Membership::ROLE_EMPLOYEE);

        $dual = User::query()->firstOrCreate(
            ['email' => 'dual@example.com'],
            [
                'name' => 'Dual Member',
                'password' => 'password',
                'email_verified_at' => now(),
            ],
        );

        $this->attach($dual, $abate, Membership::ROLE_EMPLOYEE);
        $this->attach($dual, $harbour, Membership::ROLE_EMPLOYEE);
    }

    private function member(string $name, string $email, Company $company, string $role): void
    {
        $user = User::query()->firstOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => 'password',
                'email_verified_at' => now(),
            ],
        );

        $this->attach($user, $company, $role);
    }

    private function attach(User $user, Company $company, string $role): void
    {
        Membership::query()->withoutGlobalScopes()->firstOrCreate(
            [
                'company_id' => $company->id,
                'user_id' => $user->id,
            ],
            [
                'role' => $role,
                'is_active' => true,
            ],
        );
    }
}

<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property bool $is_platform_owner
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_platform_owner' => 'boolean',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<Membership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    public function membershipFor(Company $company): ?Membership
    {
        return $this->memberships()
            ->withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('is_active', true)
            ->first();
    }

    public function isPlatformOwner(): bool
    {
        return (bool) $this->is_platform_owner;
    }

    public function belongsToCompany(Company $company): bool
    {
        if ($this->isPlatformOwner()) {
            return true;
        }

        return $this->memberships()
            ->withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('is_active', true)
            ->exists();
    }

    public function isCompanyAdmin(Company $company): bool
    {
        return $this->memberships()
            ->withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('role', Membership::ROLE_ADMIN)
            ->where('is_active', true)
            ->exists();
    }

    /**
     * @return Collection<int, Company>
     */
    public function accessibleCompanies(): Collection
    {
        if ($this->isPlatformOwner()) {
            return Company::query()->orderBy('name')->get();
        }

        $companyIds = $this->memberships()
            ->withoutGlobalScopes()
            ->where('is_active', true)
            ->pluck('company_id');

        return Company::query()
            ->whereIn('id', $companyIds)
            ->orderBy('name')
            ->get();
    }

    public function homePath(): string
    {
        if ($this->isPlatformOwner()) {
            return route('dashboard', absolute: false);
        }

        $companies = $this->accessibleCompanies();

        if ($companies->count() === 1) {
            return route('companies.show', $companies->first(), absolute: false);
        }

        return route('companies.index', absolute: false);
    }
}

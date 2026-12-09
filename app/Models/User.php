<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AccountStatus;
use App\Enums\UserRole;
use App\Support\AccountDeletionRules;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $pending_email
 * @property Carbon|null $email_verified_at
 * @property CarbonImmutable|null $deletion_requested_at
 * @property CarbonImmutable|null $suspended_at
 * @property string|null $password
 * @property UserRole $role
 * @property string|null $remember_token
 * @property string|null $two_factor_secret
 * @property CarbonImmutable|null $two_factor_confirmed_at
 * @property list<string>|null $two_factor_recovery_codes
 * @property int|null $two_factor_last_used_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden([
    'password',
    'remember_token',
    'two_factor_secret',
    'two_factor_confirmed_at',
    'two_factor_recovery_codes',
    'two_factor_last_used_at',
])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Mirror the database default so a freshly created account already reports
     * the learner role to a role check, without a reload. Admin is assigned out
     * of band and is never a default.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'role' => UserRole::Learner,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'deletion_requested_at' => 'immutable_datetime',
            'suspended_at' => 'immutable_datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'two_factor_secret' => 'encrypted',
            'two_factor_confirmed_at' => 'immutable_datetime',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_last_used_at' => 'integer',
        ];
    }

    /** @return HasMany<SocialAccount, $this> */
    public function socialAccounts(): HasMany
    {
        return $this->hasMany(SocialAccount::class);
    }

    /** @return HasMany<KnownDevice, $this> */
    public function knownDevices(): HasMany
    {
        return $this->hasMany(KnownDevice::class);
    }

    /** Whether the learner can still sign in with a password of their own. */
    public function hasPassword(): bool
    {
        return $this->password !== null && $this->password !== '';
    }

    /** Whether the learner has finished enabling two-factor authentication. */
    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_confirmed_at !== null
            && $this->two_factor_secret !== null;
    }

    /** Whether a setup was started but the first code has not confirmed it. */
    public function hasPendingTwoFactorSetup(): bool
    {
        return $this->two_factor_secret !== null
            && $this->two_factor_confirmed_at === null;
    }

    /** Whether the account is locked while its deletion window runs. */
    public function isPendingDeletion(): bool
    {
        return $this->deletion_requested_at !== null;
    }

    /** Whether an admin has locked this account out of sign-in. */
    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    /** The single status the admin account list reports. */
    public function accountStatus(): AccountStatus
    {
        return AccountStatus::for($this);
    }

    /** The moment the scheduled purge may remove the account, if it is locked. */
    public function purgeScheduledFor(): ?CarbonImmutable
    {
        return $this->deletion_requested_at?->addDays(
            AccountDeletionRules::GRACE_DAYS,
        );
    }

    /** Whether a new address is waiting for its confirmation link. */
    public function hasPendingEmailChange(): bool
    {
        return $this->pending_email !== null;
    }
}

<?php

declare(strict_types=1);

namespace App\Models;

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
 * @property string|null $password
 * @property UserRole $role
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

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
            'password' => 'hashed',
            'role' => UserRole::class,
        ];
    }

    /** @return HasMany<SocialAccount, $this> */
    public function socialAccounts(): HasMany
    {
        return $this->hasMany(SocialAccount::class);
    }

    /** Whether the learner can still sign in with a password of their own. */
    public function hasPassword(): bool
    {
        return $this->password !== null && $this->password !== '';
    }

    /** Whether the account is locked while its deletion window runs. */
    public function isPendingDeletion(): bool
    {
        return $this->deletion_requested_at !== null;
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

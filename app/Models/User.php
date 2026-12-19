<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AccountStatus;
use App\Enums\UserRole;
use App\Support\AccountDeletionRules;
use App\Support\EmailPolicy;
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
use Laravel\Cashier\Billable;
use Laravel\Cashier\Subscription;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $pending_email
 * @property Carbon|null $email_verified_at
 * @property CarbonImmutable|null $deletion_requested_at
 * @property CarbonImmutable|null $suspended_at
 * @property string|null $stripe_id
 * @property string|null $pm_type
 * @property string|null $pm_last_four
 * @property Carbon|null $trial_ends_at
 * @property Carbon|null $trial_used_at
 * @property Carbon|null $trial_ending_notified_at
 * @property string|null $pending_plan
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
    use Billable, HasFactory, Notifiable;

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
            'trial_ends_at' => 'datetime',
            'trial_used_at' => 'datetime',
            'trial_ending_notified_at' => 'datetime',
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

    /** @return HasMany<UserAgreement, $this> */
    public function agreements(): HasMany
    {
        return $this->hasMany(UserAgreement::class);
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

    /**
     * Whether Premium features are open.
     *
     * This is deliberately the single definition: an active subscription or
     * the generic card-free trial, nothing else. An expired trial or a
     * cancelled subscription that has run out closes it. The trial is checked
     * first because it needs no subscription query.
     *
     * The subscription is read through the relation query rather than the
     * relation property, so checking never loads the relation onto the model.
     */
    public function hasPremiumAccess(): bool
    {
        if ($this->onGenericTrial()) {
            return true;
        }

        $subscription = $this->subscriptions()
            ->where('type', 'default')
            ->first();

        return $subscription instanceof Subscription && $subscription->valid();
    }

    /**
     * Whether this learner may receive a practice reminder right now.
     *
     * A reminder leads to Review, which needs active Premium access, and
     * suspended or deletion-pending accounts get nothing. The saved reminder
     * choices stay in place, so reminders resume when access and the account
     * are active again.
     */
    public function canReceivePracticeReminders(): bool
    {
        return $this->hasPremiumAccess()
            && ! $this->isSuspended()
            && ! $this->isPendingDeletion();
    }

    /**
     * Whether this account has ever used the card-free trial.
     *
     * trial_ends_at is cleared when a subscription starts, so trial_used_at is
     * the permanent once-per-account marker. The additional check keeps an
     * older account that already has a generic trial from starting another.
     */
    public function hasUsedTrial(): bool
    {
        return $this->trial_used_at !== null || $this->trial_ends_at !== null;
    }

    /** Whether the card-free trial may be started right now. */
    public function canStartTrial(): bool
    {
        return $this->hasVerifiedEmail()
            && ! $this->isSuspended()
            && ! $this->hasUsedTrial()
            && ! $this->subscribed('default')
            && ! EmailPolicy::isDisposableDomain($this->email);
    }

    /** The plan the active subscription is on, if its price is recognised. */
    public function currentPlan(): ?SubscriptionPlan
    {
        return SubscriptionPlan::forStripePriceId($this->subscription('default')?->stripe_price);
    }

    /** The plan a downgrade will move to at renewal, if one is scheduled. */
    public function scheduledPlan(): ?SubscriptionPlan
    {
        return SubscriptionPlan::forSlug($this->pending_plan);
    }

    /** Whether the current agreement version has been accepted. */
    public function hasAcceptedCurrentAgreement(): bool
    {
        return $this->hasAcceptedAgreementVersion(
            (string) config('billing.agreement_version'),
        );
    }

    /** Whether a specific agreement version has been accepted. */
    public function hasAcceptedAgreementVersion(string $version): bool
    {
        return $this->agreements()
            ->where('agreement_version', $version)
            ->exists();
    }
}

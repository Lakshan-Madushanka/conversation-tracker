<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\SocialSignInOutcome;
use App\Models\SocialAccount;
use App\Models\User;
use App\Support\AccountDeletionRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Socialite\Two\User as SocialiteUser;

/**
 * Finds or creates the account behind a social sign-in.
 *
 * A linked provider identity points at its learner; a locked one that is still
 * restorable is reported as such but is not restored here, because a second
 * factor may still be owed. An unlinked identity only ever creates a new
 * account; it never attaches itself to an existing address, because matching
 * emails alone cannot prove the same person.
 */
final readonly class SignInWithSocialAccount
{
    /**
     * @return array{outcome: SocialSignInOutcome, user: User|null}
     */
    public function handle(string $provider, SocialiteUser $socialiteUser): array
    {
        $providerUserId = trim((string) $socialiteUser->getId());

        if ($providerUserId === '') {
            return ['outcome' => SocialSignInOutcome::Unusable, 'user' => null];
        }

        $linked = SocialAccount::query()
            ->with('user')
            ->where('provider', $provider)
            ->where('provider_user_id', $providerUserId)
            ->first();

        if ($linked !== null && $linked->user instanceof User) {
            return $this->signInLinked($linked->user);
        }

        $email = Str::lower(trim((string) $socialiteUser->getEmail()));

        if ($email === '') {
            return ['outcome' => SocialSignInOutcome::MissingEmail, 'user' => null];
        }

        if (User::query()->where('email', $email)->exists()) {
            return ['outcome' => SocialSignInOutcome::ExistingAccount, 'user' => null];
        }

        return $this->createAccount(
            $provider,
            $providerUserId,
            $email,
            $socialiteUser,
        );
    }

    /**
     * @return array{outcome: SocialSignInOutcome, user: User|null}
     */
    private function signInLinked(User $user): array
    {
        if ($user->isSuspended()) {
            return ['outcome' => SocialSignInOutcome::Suspended, 'user' => null];
        }

        if (! $user->isPendingDeletion()) {
            return ['outcome' => SocialSignInOutcome::SignedIn, 'user' => $user];
        }

        $requestedAt = $user->deletion_requested_at;

        if ($requestedAt === null || ! AccountDeletionRules::isRestorable($requestedAt, now())) {
            return ['outcome' => SocialSignInOutcome::Unusable, 'user' => null];
        }

        return ['outcome' => SocialSignInOutcome::Restored, 'user' => $user];
    }

    /**
     * @return array{outcome: SocialSignInOutcome, user: User|null}
     */
    private function createAccount(
        string $provider,
        string $providerUserId,
        string $email,
        SocialiteUser $socialiteUser,
    ): array {
        $verified = (bool) ($socialiteUser->user['email_verified'] ?? false);

        $user = DB::transaction(function () use ($provider, $providerUserId, $email, $socialiteUser, $verified): User {
            $user = User::query()->create([
                'name' => $this->name($socialiteUser, $email),
                'email' => $email,
                'password' => null,
            ]);

            if ($verified) {
                $user->forceFill(['email_verified_at' => now()])->save();
            }

            $user->socialAccounts()->create([
                'provider' => $provider,
                'provider_user_id' => $providerUserId,
                'email' => $email,
            ]);

            return $user;
        });

        if (! $verified) {
            $user->sendEmailVerificationNotification();
        }

        return [
            'outcome' => $verified
                ? SocialSignInOutcome::Created
                : SocialSignInOutcome::CreatedUnverified,
            'user' => $user,
        ];
    }

    private function name(SocialiteUser $socialiteUser, string $email): string
    {
        $name = trim((string) $socialiteUser->getName());

        return $name === '' ? Str::before($email, '@') : $name;
    }
}

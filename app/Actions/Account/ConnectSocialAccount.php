<?php

declare(strict_types=1);

namespace App\Actions\Account;

use App\Enums\SecurityEvent;
use App\Models\SocialAccount;
use App\Models\User;
use App\Notifications\SecurityNotice;
use App\Support\SocialProviders;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Two\User as SocialiteUser;

/**
 * Links a provider identity to the signed-in learner.
 *
 * Only a verified provider email is trusted, and an identity already linked to
 * someone else is refused. Connecting the same identity again refreshes the
 * stored address without creating a second row.
 */
final class ConnectSocialAccount
{
    /**
     * @throws ValidationException when the provider has no verified email or the identity belongs to another learner
     */
    public function handle(
        User $user,
        string $provider,
        SocialiteUser $socialiteUser,
    ): SocialAccount {
        $providerUserId = trim((string) $socialiteUser->getId());
        $email = Str::lower(trim((string) $socialiteUser->getEmail()));
        $verified = (bool) ($socialiteUser->user['email_verified'] ?? false);

        if ($providerUserId === '' || $email === '' || ! $verified) {
            throw ValidationException::withMessages([
                'provider' => SocialProviders::label($provider)
                    .' did not share a verified email address. Try connecting again.',
            ]);
        }

        $linked = SocialAccount::query()
            ->where('provider', $provider)
            ->where('provider_user_id', $providerUserId)
            ->first();

        if ($linked !== null && $linked->user_id !== $user->getKey()) {
            throw ValidationException::withMessages([
                'provider' => 'This '.SocialProviders::label($provider)
                    .' account is already connected to another account.',
            ]);
        }

        $existingProvider = SocialAccount::query()
            ->where('user_id', $user->getKey())
            ->where('provider', $provider)
            ->first();

        if (
            $existingProvider !== null
            && $existingProvider->provider_user_id !== $providerUserId
        ) {
            throw ValidationException::withMessages([
                'provider' => 'A different '.SocialProviders::label($provider)
                    .' account is already connected. Disconnect it first.',
            ]);
        }

        $created = $linked === null;

        $account = $linked ?? new SocialAccount;
        $account->user_id = $user->getKey();
        $account->provider = $provider;
        $account->provider_user_id = $providerUserId;
        $account->email = $email;
        $account->save();

        if ($created) {
            $user->notify(new SecurityNotice(
                SecurityEvent::SocialAccountConnected,
                provider: SocialProviders::label($provider),
            ));
        }

        return $account;
    }
}

<?php

declare(strict_types=1);

namespace App\Actions\Account;

use App\Enums\SecurityEvent;
use App\Models\SocialAccount;
use App\Models\User;
use App\Notifications\SecurityNotice;
use App\Support\SocialAccountRules;
use App\Support\SocialProviders;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

/**
 * Removes a provider link, unless it is the last usable way into the account.
 *
 * A learner with no password and no other provider is refused with a calm
 * message that names the way forward: set a password first.
 */
final class DisconnectSocialAccount
{
    /**
     * @throws ModelNotFoundException when the learner has no link for that provider
     * @throws ValidationException when it is the only way to sign in
     */
    public function handle(User $user, string $provider): void
    {
        $account = SocialAccount::query()
            ->where('user_id', $user->getKey())
            ->where('provider', $provider)
            ->first();

        if ($account === null) {
            throw (new ModelNotFoundException)->setModel(SocialAccount::class);
        }

        $linkedCount = SocialAccount::query()
            ->where('user_id', $user->getKey())
            ->count();

        if (! SocialAccountRules::canDisconnect($user->hasPassword(), $linkedCount)) {
            throw ValidationException::withMessages([
                'provider' => 'Set a password before disconnecting '
                    .SocialProviders::label($provider)
                    .'. It is the only way you can sign in.',
            ]);
        }

        $account->delete();

        $user->notify(new SecurityNotice(
            SecurityEvent::SocialAccountDisconnected,
            provider: SocialProviders::label($provider),
        ));
    }
}

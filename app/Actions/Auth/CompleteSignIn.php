<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Actions\Account\RestoreAccount;
use App\Models\User;
use App\Support\AccountSuspension;
use App\Support\AuthThrottleKeys;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * The one place a sign-in actually completes.
 *
 * Password, social and two-factor flows all verify their credential first and
 * arrive here once the learner may be authenticated. The account is restored
 * before the login, the session id is regenerated, and the device is recorded
 * so a first sign-in from it sends exactly one notice.
 */
final readonly class CompleteSignIn
{
    public function __construct(
        private RestoreAccount $restoreAccount,
        private RecordKnownDevice $recordKnownDevice,
    ) {}

    /**
     * @return array{restored: bool, device_token: string|null}
     */
    public function handle(
        User $user,
        bool $remember,
        bool $restore,
        ?string $deviceToken,
        ?string $userAgent,
        ?string $ip,
        bool $notifyDevice = true,
    ): array {
        if ($user->isSuspended()) {
            throw ValidationException::withMessages([
                'email' => AccountSuspension::message(),
            ]);
        }

        $restored = $restore && $this->restoreAccount->handle($user);

        Auth::guard('web')->login($user, $remember);

        session()->regenerate();

        // The learner proved they own the account. Clear the sign-in retries
        // that got them here so the next screen starts with a full budget.
        AuthThrottleKeys::clearLogin($user->email, $ip);

        $newToken = $this->recordKnownDevice->handle(
            $user,
            $deviceToken,
            $userAgent,
            $ip,
            notify: $notifyDevice,
        );

        return [
            'restored' => $restored,
            'device_token' => $newToken,
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\SecurityEvent;
use App\Models\KnownDevice;
use App\Models\User;
use App\Notifications\SecurityNotice;
use App\Support\DeviceDescription;
use Illuminate\Support\Str;

/**
 * Recognises the device a sign-in came from, or records it as a new one.
 *
 * The cookie carries the raw token; only its hash is stored, scoped to the
 * account. A first sign-in from a device sends exactly one notice; a repeat
 * only refreshes when and where it was last seen.
 */
final class RecordKnownDevice
{
    /**
     * @return string|null the raw token to put in the cookie, or null when the device was already known
     */
    public function handle(
        User $user,
        ?string $deviceToken,
        ?string $userAgent,
        ?string $ip,
        bool $notify = true,
    ): ?string {
        if ($deviceToken !== null && $deviceToken !== '') {
            $known = KnownDevice::query()
                ->where('user_id', $user->getKey())
                ->where('token_hash', hash('sha256', $deviceToken))
                ->first();

            if ($known !== null) {
                $known->forceFill([
                    'last_seen_at' => now(),
                    'user_agent' => $userAgent,
                    'ip_address' => $ip,
                ])->save();

                return null;
            }
        }

        $token = Str::random(40);

        KnownDevice::query()->create([
            'user_id' => $user->getKey(),
            'token_hash' => hash('sha256', $token),
            'user_agent' => $userAgent,
            'ip_address' => $ip,
            'last_seen_at' => now(),
        ]);

        if ($notify) {
            $user->notify(new SecurityNotice(
                SecurityEvent::NewDeviceSignIn,
                device: DeviceDescription::fromUserAgent($userAgent),
                ip: $ip,
            ));
        }

        return $token;
    }
}
